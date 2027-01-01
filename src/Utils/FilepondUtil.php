<?php

declare(strict_types=1);

namespace RahulHaque\Filepond\Utils;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use RahulHaque\Filepond\Exceptions\InvalidChunkException;
use RahulHaque\Filepond\Models\Filepond;

class FilepondUtil
{
    /**
     * Create encrypted filepond id
     *
     * @return string
     */
    public static function makeFilepondId(mixed $value)
    {
        return Crypt::encrypt($value);
    }

    /**
     * Get the filepond id from encrypted content
     *
     * @return mixed
     */
    public static function getFilepondId(string $content)
    {
        return Crypt::decrypt($content)['id'];
    }

    /**
     * Convert the request to prioritize file first
     *
     * @see https://github.com/laravel/framework/issues/61356
     *
     * @return array
     */
    public static function convertRequest(Request $request)
    {
        return array_replace_recursive($request->all(), $request->allFiles());
    }

    /**
     * Get the file field name
     *
     * @return string|null
     */
    public static function getField(Request $request)
    {
        return array_key_first(Arr::dot(self::convertRequest($request)));
    }

    /**
     * Get the file from request
     *
     * @return \Illuminate\Http\UploadedFile|\Illuminate\Http\UploadedFile[]|null
     */
    public static function getUploadedFile(Request $request)
    {
        $field = self::getField($request);

        return $request->file($field);
    }

    /**
     * Get the metadata from request
     *
     * @return array|null
     */
    public static function getMetadata(Request $request)
    {
        $field = self::getField($request);

        return json_decode($request->post($field) ?: '', true);
    }

    /**
     * Check if the file size is within the max previewable size
     *
     * @return bool
     */
    public static function isPreviewable(int $fileSize)
    {
        $previewableSize = config('filepond.max_previewable_file_size');

        return $previewableSize === null || $fileSize <= $previewableSize * 1024;
    }

    /**
     * Sanitize the client supplied file name to prevent path traversal
     * and directory separator attacks on the local filesystem
     *
     *
     * @throws InvalidChunkException
     */
    public static function sanitizeFilename(?string $filename): string
    {
        if ($filename === null || trim($filename) === '' || str_contains($filename, "\0")) {
            throw new InvalidChunkException('Invalid file name received.');
        }

        // Normalize backslashes to forward slashes and extract the base
        // name so that any path traversal attempt is stripped away
        $basename = basename(str_replace('\\', '/', $filename));

        if ($basename !== $filename || $basename === '.' || $basename === '..') {
            throw new InvalidChunkException('Invalid file name received.');
        }

        return $basename;
    }

    /**
     * Ensure the FilePond upload belongs to the current user
     *
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException
     */
    public static function authorizeOwner(Filepond $filepond): void
    {
        $userId = auth()->id();

        $isOwner = $filepond->created_by === null
            ? $userId === null
            : $userId !== null && (string) $filepond->created_by === (string) $userId;

        if (! $isOwner) {
            abort(403, 'This FilePond upload does not belong to you.');
        }
    }

    /**
     * Reject the request when the given size in bytes exceeds the
     * configured maximum chunk combined size in kilobytes
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException
     */
    public static function assertMaxFileSize(int $bytes): void
    {
        $maxChunkCombinedSize = config('filepond.max_chunk_combined_size');

        if ($maxChunkCombinedSize !== null && $bytes > ((int) $maxChunkCombinedSize) * 1024) {
            abort(413, 'The file exceeds the maximum allowed size of '.((int) $maxChunkCombinedSize).' kilobytes.');
        }
    }

    /**
     * Reject the file when its extension matches the configured blocklist.
     * Entries may use * and ? wildcards, for example php* matches php,
     * php3 and phps. Matching is case-insensitive. Only the final
     * extension is checked, because that is what a web server executes.
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException
     * @throws InvalidChunkException
     */
    public static function assertAllowedExtension(string $extension): void
    {
        $blocked = config('filepond.blocked_extensions');

        if ($blocked === null || $extension === '') {
            return;
        }

        $extension = strtolower($extension);

        foreach ((array) $blocked as $pattern) {
            if (fnmatch(strtolower((string) $pattern), $extension)) {
                throw new InvalidChunkException('This file type is not allowed.');
            }
        }
    }

    /**
     * Check if the mimetype is a passive type that is safe to render inline.
     * Active content types such as html, svg and xml are never safe.
     */
    public static function isSafeInlineMimetype(string $mimetype): bool
    {
        $mimetype = strtolower(trim(explode(';', $mimetype)[0]));

        if ($mimetype === 'application/pdf') {
            return true;
        }

        if (str_starts_with($mimetype, 'image/')) {
            return $mimetype !== 'image/svg+xml';
        }

        return str_starts_with($mimetype, 'audio/') || str_starts_with($mimetype, 'video/');
    }

    /**
     * Check if the FilePond upload has passed its expiration time
     */
    public static function isExpired(Filepond $filepond): bool
    {
        return $filepond->expires_at !== null && $filepond->expires_at->isPast();
    }

    /**
     * Resolve id from request
     *
     * Support: Filepond v4 and v5
     *
     * @return mixed
     */
    public static function getFilepondIdFromRequest(Request $request)
    {
        $content = $request->input('patch') ?? $request->input('id');

        if ($content === null) {
            $content = $request->getContent();
        }

        return self::getFilepondId($content);
    }
}
