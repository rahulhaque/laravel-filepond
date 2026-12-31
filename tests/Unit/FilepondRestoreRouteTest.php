<?php

declare(strict_types=1);

namespace RahulHaque\Filepond\Tests\Unit;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RahulHaque\Filepond\Models\Filepond;
use RahulHaque\Filepond\Services\FilepondService;
use RahulHaque\Filepond\Tests\TestCase;
use RahulHaque\Filepond\Tests\User;
use RahulHaque\Filepond\Utils\FilepondUtil;
use Symfony\Component\HttpKernel\Exception\HttpException;

class FilepondRestoreRouteTest extends TestCase
{
    #[Test]
    public function can_restore_filepond_file_upload_request(): void
    {
        Storage::disk(config('filepond.temp_disk', 'local'))->deleteDirectory(config('filepond.temp_folder', 'filepond/temp'));

        $user = User::factory()->create();

        $file = UploadedFile::fake()->image('avatar.png', 100, 100);

        $responseAfterProcess = $this
            ->actingAs($user)
            ->post(route('filepond-process'), [
                'avatar' => $file,
            ], [
                'Content-Type' => 'multipart/form-data',
                'Accept' => 'application/json',
            ]);

        $serverId = $responseAfterProcess->content();

        $responseAfterRestore = $this
            ->actingAs($user)
            ->get(route('filepond-head', ['restore' => $serverId]));

        $responseAfterRestore->assertStatus(200);
        $responseAfterRestore->assertHeader('Content-Type', 'image/png');
        $responseAfterRestore->assertHeader('Content-Disposition', 'inline; filename=avatar.png');
        $responseAfterRestore->assertHeader('Content-Length', (string) $file->getSize());
        $responseAfterRestore->assertHeader('Access-Control-Expose-Headers', 'Content-Disposition, Content-Length, X-Content-Transfer-Id');
        $this->assertEquals($file->getContent(), $responseAfterRestore->streamedContent());
    }

    #[Test]
    public function restore_serves_active_content_as_sandboxed_attachment(): void
    {
        Storage::disk(config('filepond.temp_disk', 'local'))->deleteDirectory(config('filepond.temp_folder', 'filepond/temp'));

        $user = User::factory()->create();

        $file = new UploadedFile(
            tap(tempnam(sys_get_temp_dir(), 'xss'), fn ($path) => file_put_contents($path, '<script>alert(1)</script>')),
            'xss.html',
            'text/html',
            null,
            true
        );

        $serverId = $this
            ->actingAs($user)
            ->post(route('filepond-process'), ['doc' => $file], ['Accept' => 'application/json'])
            ->content();

        $response = $this
            ->actingAs($user)
            ->get(route('filepond-head', ['restore' => $serverId]));

        $response->assertStatus(200);
        $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
    }

    #[Test]
    public function cannot_restore_upload_owned_by_another_user(): void
    {
        Storage::disk(config('filepond.temp_disk', 'local'))->deleteDirectory(config('filepond.temp_folder', 'filepond/temp'));

        $owner = User::factory()->create();
        $other = User::factory()->create();

        $serverId = $this
            ->actingAs($owner)
            ->post(route('filepond-process'), [
                'avatar' => UploadedFile::fake()->image('avatar.png', 100, 100),
            ], ['Accept' => 'application/json'])
            ->content();

        $this
            ->actingAs($other)
            ->get(route('filepond-head', ['restore' => $serverId]))
            ->assertStatus(403);

        $this
            ->actingAs($owner)
            ->get(route('filepond-head', ['restore' => $serverId]))
            ->assertStatus(200);
    }

    #[Test]
    public function cannot_restore_user_upload_as_guest_or_guest_upload_as_user(): void
    {
        Storage::disk(config('filepond.temp_disk', 'local'))->deleteDirectory(config('filepond.temp_folder', 'filepond/temp'));

        $user = User::factory()->create();

        $userUpload = Filepond::create([
            'filepath' => 'filepond/temp/user.txt',
            'filename' => 'user.txt',
            'extension' => 'txt',
            'mimetype' => 'text/plain',
            'disk' => 'public',
            'created_by' => $user->id,
            'expires_at' => now()->addMinutes(30),
        ]);

        $guestUpload = Filepond::create([
            'filepath' => 'filepond/temp/guest.txt',
            'filename' => 'guest.txt',
            'extension' => 'txt',
            'mimetype' => 'text/plain',
            'disk' => 'public',
            'created_by' => null,
            'expires_at' => now()->addMinutes(30),
        ]);

        // Call the service directly so the guest case does not depend on route middleware
        $service = app(FilepondService::class);

        try {
            $service->restore(FilepondUtil::makeFilepondId(['id' => $userUpload->id]));
            $this->fail('Expected a 403 for a guest restoring a user upload.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->actingAs($user);

        try {
            $service->restore(FilepondUtil::makeFilepondId(['id' => $guestUpload->id]));
            $this->fail('Expected a 403 for a user restoring a guest upload.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    #[Test]
    public function cannot_restore_expired_upload(): void
    {
        Storage::disk(config('filepond.temp_disk', 'local'))->deleteDirectory(config('filepond.temp_folder', 'filepond/temp'));

        $user = User::factory()->create();

        $serverId = $this
            ->actingAs($user)
            ->post(route('filepond-process'), [
                'avatar' => UploadedFile::fake()->image('avatar.png', 100, 100),
            ], ['Accept' => 'application/json'])
            ->content();

        Filepond::find(FilepondUtil::getFilepondId($serverId))->update(['expires_at' => now()->subMinute()]);

        $this
            ->actingAs($user)
            ->get(route('filepond-head', ['restore' => $serverId]))
            ->assertStatus(404);
    }

    #[Test]
    public function cannot_restore_file_exceeding_max_previewable_size(): void
    {
        Storage::disk(config('filepond.temp_disk', 'local'))->deleteDirectory(config('filepond.temp_folder', 'filepond/temp'));

        $user = User::factory()->create();

        $responseAfterProcess = $this
            ->actingAs($user)
            ->post(route('filepond-process'), [
                'video' => UploadedFile::fake()->createWithContent('large-video.mp4', str_repeat('a', 5000)),
            ], [
                'Content-Type' => 'multipart/form-data',
                'Accept' => 'application/json',
            ]);

        $serverId = $responseAfterProcess->content();

        // Set max previewable size to 1KB — file is 5KB so restore should be refused
        config(['filepond.max_previewable_file_size' => 1]);

        $responseAfterRestore = $this
            ->actingAs($user)
            ->get(route('filepond-head', ['restore' => $serverId]));

        $responseAfterRestore->assertStatus(413);
    }

    #[Test]
    public function cannot_restore_with_missing_token(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('filepond-head', ['restore' => '']));

        $response->assertStatus(400);
    }

    #[Test]
    public function cannot_restore_with_invalid_token(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('filepond-head', ['restore' => 'invalid-encrypted-token']));

        $response->assertStatus(404);
    }

    #[Test]
    public function cannot_restore_non_existent_record(): void
    {
        $user = User::factory()->create();

        $token = FilepondUtil::makeFilepondId(['id' => 999999]);

        $response = $this
            ->actingAs($user)
            ->get(route('filepond-head', ['restore' => $token]));

        $response->assertStatus(404);
    }

    #[Test]
    public function cannot_restore_when_file_is_missing_on_disk(): void
    {
        Storage::disk(config('filepond.temp_disk', 'local'))->deleteDirectory(config('filepond.temp_folder', 'filepond/temp'));

        $user = User::factory()->create();

        $responseAfterProcess = $this
            ->actingAs($user)
            ->post(route('filepond-process'), [
                'avatar' => UploadedFile::fake()->image('avatar.png', 100, 100),
            ], [
                'Content-Type' => 'multipart/form-data',
                'Accept' => 'application/json',
            ]);

        $serverId = $responseAfterProcess->content();
        $id = FilepondUtil::getFilepondId($serverId);
        $filepond = Filepond::find($id);

        Storage::disk(config('filepond.temp_disk', 'local'))->delete($filepond->filepath);

        $responseAfterRestore = $this
            ->actingAs($user)
            ->get(route('filepond-head', ['restore' => $serverId]));

        $responseAfterRestore->assertStatus(404);
    }
}
