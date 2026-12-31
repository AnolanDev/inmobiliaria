/**
 * Uploads files one at a time: each file is sent to the Livewire property,
 * then the component's action processes and saves it in its own request.
 * A file that fails (too large, wrong type, out of memory) is listed with
 * its reason and the rest carry on.
 *
 * The action must return { saved: boolean, message: string|null }.
 * Files over maxBytes are refused here, before sending anything: the server
 * would reject them anyway, after a long wait.
 */
export default ({ property, action, maxBytes, messages }) => ({
    total: 0,
    saved: 0,
    percent: 0,
    busy: false,
    failures: [],

    progressText() {
        return messages.progress.replace(':saved', this.saved).replace(':total', this.total);
    },

    async upload(fileList) {
        const files = Array.from(fileList ?? []);

        if (files.length === 0 || this.busy) {
            return;
        }

        this.total = files.length;
        this.saved = 0;
        this.failures = [];
        this.busy = true;

        for (const file of files) {
            const message = await this.uploadOne(file);

            if (message === null) {
                this.saved++;
            } else {
                this.failures.push({ name: file.name, message });
            }
        }

        this.busy = false;
        this.percent = 0;

        if (this.$refs.input) {
            this.$refs.input.value = '';
        }
    },

    async uploadOne(file) {
        if (file.size > maxBytes) {
            return messages.tooLarge;
        }

        this.percent = 0;

        const uploaded = await new Promise((resolve) => {
            this.$wire.$upload(
                property,
                file,
                () => resolve(true),
                () => resolve(false),
                (event) => { this.percent = event.detail.progress; },
            );
        });

        if (!uploaded) {
            return messages.uploadFailed;
        }

        try {
            const result = await this.$wire.$call(action);

            return result?.saved ? null : (result?.message ?? messages.uploadFailed);
        } catch {
            return messages.uploadFailed;
        }
    },
});
