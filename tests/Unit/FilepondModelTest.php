<?php

declare(strict_types=1);

namespace RahulHaque\Filepond\Tests\Unit;

use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RahulHaque\Filepond\Models\Filepond;
use RahulHaque\Filepond\Tests\TestCase;
use RahulHaque\Filepond\Tests\User;
use RahulHaque\Filepond\Utils\FilepondUtil;
use Symfony\Component\HttpKernel\Exception\HttpException;

class FilepondModelTest extends TestCase
{
    #[Test]
    public function can_insert_to_filepond_model()
    {
        $data = [
            'filepath' => Storage::disk(config('filepond.disk', 'public'))->path('fake_filename.png'),
            'filename' => 'fake_filename.png',
            'extension' => 'png',
            'mimetype' => 'image/png',
            'disk' => 'filepond',
            'created_by' => 1,
            'expires_at' => now()->addMinutes(30),
        ];

        Filepond::create($data);

        $this->assertDatabaseHas('fileponds', $data);
    }

    #[Test]
    public function can_update_filepond_model()
    {
        $filepond = Filepond::create([
            'filepath' => Storage::disk(config('filepond.disk', 'public'))->path('fake_filename.png'),
            'filename' => 'fake_filename.png',
            'extension' => 'png',
            'mimetype' => 'image/png',
            'disk' => 'filepond',
            'created_by' => 1,
            'expires_at' => now()->addMinutes(30),
        ]);

        $filename = 'new_filename.png';

        $filepond->filename = $filename;
        $filepond->save();

        $this->assertEquals(true, $filepond->filename === $filename);
    }

    #[Test]
    public function can_soft_delete_filepond_model()
    {
        $filepond = Filepond::create([
            'filepath' => Storage::disk(config('filepond.disk', 'public'))->path('fake_filename.png'),
            'filename' => 'fake_filename.png',
            'extension' => 'png',
            'mimetype' => 'image/png',
            'disk' => 'filepond',
            'created_by' => 1,
            'expires_at' => now()->addMinutes(30),
        ]);

        $filepond->delete();

        $this->assertSoftDeleted($filepond);
    }

    #[Test]
    public function owned_scope_limits_guests_to_uploads_without_owner(): void
    {
        $guestUpload = $this->makeFilepond(null);
        $this->makeFilepond(1);

        $this->assertSame([$guestUpload->id], Filepond::owned()->pluck('id')->all());
    }

    #[Test]
    public function owned_scope_limits_users_to_their_own_uploads(): void
    {
        $user = User::factory()->create();

        $owned = $this->makeFilepond($user->id);
        $this->makeFilepond(null);
        $this->makeFilepond($user->id + 1);

        $this->actingAs($user);

        $this->assertSame([$owned->id], Filepond::owned()->pluck('id')->all());
    }

    #[Test]
    public function authorize_owner_compares_ids_as_strings(): void
    {
        // Ids sharing a numeric prefix must not be treated as the same owner
        $filepond = $this->makeFilepond('550e8400-aaaa');

        $this->actingAs($this->makeUuidUser('550e8400-bbbb'));

        try {
            FilepondUtil::authorizeOwner($filepond);
            $this->fail('Expected a 403 for a different owner.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->actingAs($this->makeUuidUser('550e8400-aaaa'));

        FilepondUtil::authorizeOwner($filepond);
        $this->addToAssertionCount(1);
    }

    #[Test]
    public function can_force_delete_filepond_model()
    {
        $filepond = Filepond::create([
            'filepath' => Storage::disk(config('filepond.disk', 'public'))->path('fake_filename.png'),
            'filename' => 'fake_filename.png',
            'extension' => 'png',
            'mimetype' => 'image/png',
            'disk' => 'filepond',
            'created_by' => 1,
            'expires_at' => now()->addMinutes(30),
        ]);

        $filepond->forceDelete();

        $this->assertDatabaseCount('fileponds', 0);
    }

    private function makeUuidUser(string $id): User
    {
        // Non incrementing keys are not cast to integers by Eloquent
        $user = new User;
        $user->incrementing = false;
        $user->forceFill(['id' => $id]);

        return $user;
    }

    private function makeFilepond(int|string|null $createdBy): Filepond
    {
        return Filepond::create([
            'filepath' => 'fake_filename.png',
            'filename' => 'fake_filename.png',
            'extension' => 'png',
            'mimetype' => 'image/png',
            'disk' => 'filepond',
            'created_by' => $createdBy,
            'expires_at' => now()->addMinutes(30),
        ]);
    }
}
