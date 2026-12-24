<?php

declare(strict_types=1);

namespace RahulHaque\Filepond\Tests\Unit;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RahulHaque\Filepond\Exceptions\InvalidChunkException;
use RahulHaque\Filepond\Models\Filepond;
use RahulHaque\Filepond\Tests\TestCase;
use RahulHaque\Filepond\Tests\User;

class FilepondChunkSecurityTest extends TestCase
{
    #[Test]
    public function rejects_path_traversal_in_upload_name_header(): void
    {
        $user = User::factory()->create();

        $serverId = $this->initChunkUpload($user, 5);

        $id = Crypt::decrypt($serverId)['id'];

        $this->withoutExceptionHandling();

        $this->expectException(InvalidChunkException::class);

        $this->patchChunk($user, $serverId, 'hello', 0, 5, '../../pwned.txt');
    }

    #[Test]
    public function rejects_path_traversal_without_writing_files(): void
    {
        $user = User::factory()->create();

        $serverId = $this->initChunkUpload($user, 5);

        $id = Crypt::decrypt($serverId)['id'];

        $response = $this->patchChunk($user, $serverId, 'hello', 0, 5, '../pwned.txt');

        $response->assertStatus(400);

        $filepond = Filepond::find($id);

        $this->assertSame('', $filepond->filepath);
        $this->assertSame('', $filepond->filename);

        Storage::disk(config('filepond.temp_disk', 'local'))->assertMissing('pwned.txt');
        Storage::disk(config('filepond.temp_disk', 'local'))->assertMissing(config('filepond.temp_folder', 'filepond/temp').'/pwned.txt');
        Storage::disk(config('filepond.temp_disk', 'local'))->assertMissing(config('filepond.temp_folder', 'filepond/temp').'/'.$id.'/pwned.txt');
    }

    #[Test]
    public function rejects_chunks_from_other_users(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();

        $serverId = $this->initChunkUpload($owner, 5);

        $this->patchChunk($attacker, $serverId, 'hello', 0, 5)->assertForbidden();

        $this
            ->actingAs($attacker)
            ->head(route('filepond-patch', ['patch' => $serverId]))
            ->assertForbidden();

        $this
            ->actingAs($attacker)
            ->call('DELETE', route('filepond-revert'), [], [], [], [], $serverId)
            ->assertForbidden();

        $this->assertNotNull(Filepond::find(Crypt::decrypt($serverId)['id']));
    }

    #[Test]
    public function rejects_upload_length_over_max_chunk_combined_size(): void
    {
        Config::set('filepond.max_chunk_combined_size', 1); // 1 KB

        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->post(route('filepond-process'), [], [
                'Upload-Length' => 2048,
            ]);

        $response->assertStatus(413);
    }

    #[Test]
    public function rejects_chunks_over_max_chunk_combined_size(): void
    {
        $user = User::factory()->create();

        $serverId = $this->initChunkUpload($user, 2048);

        Config::set('filepond.max_chunk_combined_size', 1); // 1 KB

        $response = $this->patchChunk($user, $serverId, str_repeat('f', 2048), 0, 2048);

        $response->assertStatus(413);
    }

    #[Test]
    public function ignores_chunks_after_upload_finalized(): void
    {
        $user = User::factory()->create();

        $serverId = $this->initChunkUpload($user, 8);

        $this->patchChunk($user, $serverId, 'AAAA', 0, 8)->assertHeader('Upload-Offset', 4);

        $this->patchChunk($user, $serverId, 'BBBB', 4, 8)->assertHeader('Upload-Offset', 8);

        $id = Crypt::decrypt($serverId)['id'];

        $filepond = Filepond::find($id);

        $finalFilepath = $filepond->filepath;

        Storage::disk(config('filepond.temp_disk', 'local'))->assertExists($finalFilepath);

        // Attempt to re-finalize the completed upload with different content
        $response = $this->patchChunk($user, $serverId, 'x', 0, 1, 'evil.txt');

        $response->assertHeader('Upload-Offset', 0);

        $filepond->refresh();

        $this->assertSame($finalFilepath, $filepond->filepath);
        $this->assertSame('test-file.txt', $filepond->filename);

        Storage::disk(config('filepond.temp_disk', 'local'))->assertExists($finalFilepath);
        Storage::disk(config('filepond.temp_disk', 'local'))->assertMissing(config('filepond.temp_folder', 'filepond/temp').'/'.$id.'/'.$id.'.temp');
        Storage::disk(config('filepond.temp_disk', 'local'))->assertMissing(config('filepond.temp_folder', 'filepond/temp').'/'.$id.'/evil.txt');
    }

    #[Test]
    public function ignores_chunks_after_upload_expired(): void
    {
        $user = User::factory()->create();

        $serverId = $this->initChunkUpload($user, 5);

        $id = Crypt::decrypt($serverId)['id'];

        Filepond::find($id)->update(['expires_at' => now()->subMinute()]);

        $response = $this->patchChunk($user, $serverId, 'hello', 0, 5);

        $response->assertHeader('Upload-Offset', 0);

        $filepond = Filepond::find($id);

        $this->assertSame('', $filepond->filepath);
        $this->assertSame('', $filepond->filename);

        Storage::disk(config('filepond.temp_disk', 'local'))->assertMissing(config('filepond.temp_folder', 'filepond/temp').'/'.$id.'/'.$id.'.temp');
    }

    #[Test]
    public function allows_uploads_from_the_owner_with_safe_file_names(): void
    {
        $user = User::factory()->create();

        $serverId = $this->initChunkUpload($user, 5);

        $this->patchChunk($user, $serverId, 'hello', 0, 5, 'safe file-name.txt')
            ->assertHeader('Upload-Offset', 5);

        $id = Crypt::decrypt($serverId)['id'];

        $filepond = Filepond::find($id);

        $this->assertSame('safe file-name.txt', $filepond->filename);
        $this->assertSame('text/plain', $filepond->mimetype);

        Storage::disk(config('filepond.temp_disk', 'local'))->assertExists($filepond->filepath);
    }

    /**
     * Initialize a chunk upload for the given user and return the server id
     */
    private function initChunkUpload(Authenticatable $user, int $uploadLength): string
    {
        Storage::disk(config('filepond.temp_disk', 'local'))->deleteDirectory(config('filepond.temp_folder', 'filepond/temp'));

        $response = $this
            ->actingAs($user)
            ->post(route('filepond-process'), [], [
                'Upload-Length' => $uploadLength,
            ]);

        $response->assertSuccessful();

        return $response->content();
    }

    /**
     * Send a single chunk for the given server id as the given user
     */
    private function patchChunk(Authenticatable $user, string $serverId, string $chunk, int $uploadOffset, int $uploadLength, string $uploadName = 'test-file.txt')
    {
        return $this
            ->actingAs($user)
            ->call(
                method: 'PATCH',
                uri: route('filepond-patch', ['patch' => $serverId]),
                content: $chunk,
                server: $this->transformHeadersToServerVars([
                    'Content-Length' => strlen($chunk),
                    'Upload-Length' => $uploadLength,
                    'Upload-Name' => $uploadName,
                    'Upload-Offset' => $uploadOffset,
                    'Content-Type' => 'application/offset+octet-stream',
                ])
            );
    }
}
