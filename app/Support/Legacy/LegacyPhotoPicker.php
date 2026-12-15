<?php

namespace App\Support\Legacy;

use App\Support\InvalidPhoto;
use App\Support\PhotoProcessor;
use App\Support\UploadLimit;

/**
 * Which version of an image of the previous website can be imported:
 * "original" first and then the next sizes down, skipping the ones that
 * are missing, leave the folder, weigh more than the photo maximum or fail
 * PhotoProcessor's checks (real type, megapixels). Nothing is decoded.
 */
final readonly class LegacyPhotoPicker
{
    public function __construct(
        private PhotoProcessor $photoProcessor,
        private UploadLimit $uploadLimit,
    ) {}

    /**
     * @param  list<array{size: string, reference: string}>  $versions  largest first
     * @return array{candidates: list<array{size: string, relative: string, path: string}>, problem: string|null}
     *                                                                                                            the usable versions, largest first, and why the largest one is not among them
     */
    public function candidates(array $versions, LegacyFiles $files): array
    {
        $candidates = [];
        $problem = null;
        $maxKilobytes = $this->uploadLimit->kilobytes(config()->integer('media.photos.max_kilobytes'));

        foreach ($versions as $version) {
            $relative = LegacyFiles::relative($version['reference']);
            $path = $relative === null ? null : $files->find($relative);

            if ($relative === null) {
                $reason = $this->outsideFolder();
            } elseif ($path === null) {
                $reason = $this->missing($relative);
            } else {
                $reason = $this->rejection($path, $maxKilobytes);

                if ($reason === null) {
                    $candidates[] = ['size' => $version['size'], 'relative' => $relative, 'path' => $path];

                    continue;
                }
            }

            if ($candidates === []) {
                $problem ??= $reason;
            }
        }

        return ['candidates' => $candidates, 'problem' => $problem];
    }

    private function outsideFolder(): string
    {
        return __('its path leaves the folder of the previous website');
    }

    private function missing(string $relative): string
    {
        return __(':path does not exist', ['path' => $relative]);
    }

    private function rejection(string $path, int $maxKilobytes): ?string
    {
        if ((int) ceil(((int) filesize($path)) / 1024) > $maxKilobytes) {
            return __('it weighs more than :max', ['max' => UploadLimit::label($maxKilobytes)]);
        }

        try {
            $this->photoProcessor->ensureProcessable($path);
        } catch (InvalidPhoto $exception) {
            return $exception->getMessage();
        }

        return null;
    }
}
