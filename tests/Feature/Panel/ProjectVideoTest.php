<?php

use App\Enums\VideoSource;
use App\Models\Project;
use App\Models\ProjectMedia;
use App\Models\User;
use App\Support\UploadLimit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
});

function videoSection(User $actor, Project $project): Testable
{
    return Livewire::actingAs($actor)->test('projects.video', ['project' => $project]);
}

/** The start of an MP4 file: enough for its type to be recognized. */
function fakeMp4(string $name = 'recorrido.mp4'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free");
}

describe('link', function () {
    it('keeps only the provider and the id of the video', function (string $url, string $provider, string $id) {
        $project = Project::factory()->create();

        videoSection(User::factory()->editor()->create(), $project)
            ->set('videoUrl', $url)
            ->call('saveLink')
            ->assertHasNoErrors();

        $project->refresh();

        expect($project->video_source)->toBe(VideoSource::Link)
            ->and($project->video_provider)->toBe($provider)
            ->and($project->video_external_id)->toBe($id);
    })->with([
        'YouTube' => ['https://www.youtube.com/watch?v=AbCdEfGhIj0&t=30s', 'youtube', 'AbCdEfGhIj0'],
        'short YouTube' => ['https://youtu.be/AbCdEfGhIj0', 'youtube', 'AbCdEfGhIj0'],
        'Vimeo' => ['https://vimeo.com/123456789', 'vimeo', '123456789'],
    ]);

    it('rejects links that are not YouTube or Vimeo videos', function (string $url) {
        $project = Project::factory()->create();

        videoSection(User::factory()->editor()->create(), $project)
            ->set('videoUrl', $url)
            ->call('saveLink')
            ->assertHasErrors('videoUrl');

        expect($project->fresh()?->video_source)->toBe(VideoSource::None);
    })->with([
        'other site' => 'https://videos.example.com/watch?v=AbCdEfGhIj0',
        'look-alike domain' => 'https://youtube.com.example.com/watch?v=AbCdEfGhIj0',
        'javascript' => 'javascript:alert(1)',
    ]);

    it('deletes a previously uploaded video file', function () {
        $project = Project::factory()->create();
        $section = videoSection(User::factory()->editor()->create(), $project);
        $section->set('videoFile', fakeMp4())->call('saveVideoFile');
        $file = (string) $project->fresh()?->video_path;

        $section->set('videoUrl', 'https://youtu.be/AbCdEfGhIj0')->call('saveLink');

        expect(Storage::disk('public')->exists($file))->toBeFalse()
            ->and($project->fresh()?->video_path)->toBeNull();
    });

    it('loads nothing from YouTube until someone clicks play', function () {
        $project = Project::factory()->create([
            'video_source' => VideoSource::Link,
            'video_provider' => 'youtube',
            'video_external_id' => 'AbCdEfGhIj0',
        ]);

        $this->actingAs(User::factory()->advisor()->create())
            ->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('data-test="video-link-preview"', escape: false)
            ->assertDontSee('src="https://www.youtube', escape: false)
            ->assertDontSee('src="https://img.youtube', escape: false);
    });
});

describe('file', function () {
    it('saves an .mp4 video', function () {
        $project = Project::factory()->create();

        videoSection(User::factory()->editor()->create(), $project)
            ->set('videoFile', fakeMp4())
            ->call('saveVideoFile')
            ->assertReturned(['saved' => true, 'message' => null]);

        $project->refresh();

        expect($project->video_source)->toBe(VideoSource::Upload)
            ->and(Storage::disk('public')->exists((string) $project->video_path))->toBeTrue();
    });

    it('rejects files that are not really MP4', function (UploadedFile $file) {
        $project = Project::factory()->create();

        videoSection(User::factory()->editor()->create(), $project)
            ->set('videoFile', $file)
            ->call('saveVideoFile')
            ->assertReturned(['saved' => false, 'message' => __('Only .mp4 videos are accepted.')]);

        expect($project->fresh()?->video_source)->toBe(VideoSource::None)
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    })->with([
        'text named .mp4' => fn () => UploadedFile::fake()->createWithContent('falso.mp4', 'esto no es un video'),
        'MP4 named .mov' => fn () => fakeMp4('recorrido.mov'),
    ]);

    it('rejects a video over the limit, suggesting a link', function () {
        app()->instance(UploadLimit::class, new UploadLimit('0', '0'));
        config(['media.video.max_kilobytes' => 1024, 'livewire.temporary_file_upload.rules' => ['required', 'file']]);
        $project = Project::factory()->create();

        videoSection(User::factory()->editor()->create(), $project)
            ->set('videoFile', UploadedFile::fake()->create('largo.mp4', 1025, 'video/mp4'))
            ->call('saveVideoFile')
            ->assertReturned(['saved' => false, 'message' => __('The video weighs more than :max. Compress it (for example with HandBrake, "Fast 720p30") or use a YouTube or Vimeo link.', ['max' => '1 MB'])]);
    });

    it('shows the real limit of the server', function () {
        app()->instance(UploadLimit::class, new UploadLimit('8M', '64M'));
        config(['media.video.max_kilobytes' => 51200]);

        videoSection(User::factory()->editor()->create(), Project::factory()->create())
            ->set('mode', 'upload')
            ->assertSee(__('Only .mp4, up to :max. A YouTube or Vimeo link is better: it takes no space on the server.', ['max' => '8 MB']));
    });
});

describe('poster', function () {
    it('uses the cover photo until a poster is uploaded', function () {
        $project = Project::factory()->create(['video_source' => VideoSource::Link, 'video_provider' => 'vimeo', 'video_external_id' => '123456789']);
        $cover = ProjectMedia::factory()->for($project)->cover()->create();

        expect($project->videoPosterUrl())->toBe($cover->webUrl());

        videoSection(User::factory()->editor()->create(), $project)
            ->set('poster', fakePhoto('portada-video.jpg'))
            ->call('savePoster')
            ->assertReturned(['saved' => true, 'message' => null]);

        $project->refresh();

        expect($project->video_poster_path)->not->toBeNull()
            ->and(Storage::disk('public')->exists((string) $project->video_poster_path))->toBeTrue()
            ->and($project->videoPosterUrl())->not->toBe($cover->webUrl());
    });

    it('goes back to the cover photo when the poster is removed', function () {
        $project = Project::factory()->create(['video_source' => VideoSource::Link, 'video_provider' => 'vimeo', 'video_external_id' => '123456789']);
        $section = videoSection(User::factory()->editor()->create(), $project);
        $section->set('poster', fakePhoto('portada-video.jpg'))->call('savePoster');

        $section->call('removePoster');

        expect($project->fresh()?->video_poster_path)->toBeNull()
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    });
});

it('removes the video and its files', function () {
    $project = Project::factory()->create();
    $section = videoSection(User::factory()->editor()->create(), $project);
    $section->set('videoFile', fakeMp4())->call('saveVideoFile');
    $section->set('poster', fakePhoto('portada-video.jpg'))->call('savePoster');

    $section->call('removeVideo');

    $project->refresh();

    expect($project->video_source)->toBe(VideoSource::None)
        ->and($project->video_path)->toBeNull()
        ->and($project->video_poster_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('forbids advisors every change', function (string $action) {
    $project = Project::factory()->create();

    videoSection(User::factory()->advisor()->create(), $project)
        ->set('videoUrl', 'https://youtu.be/AbCdEfGhIj0')
        ->call($action)
        ->assertForbidden();

    expect($project->fresh()?->video_source)->toBe(VideoSource::None);
})->with(['saveLink', 'saveVideoFile', 'savePoster', 'removePoster', 'removeVideo']);
