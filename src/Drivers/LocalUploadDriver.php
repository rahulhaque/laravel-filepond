<?php

declare(strict_types=1);

namespace RahulHaque\Filepond\Drivers;

use Illuminate\Http\Request;
use Illuminate\Http\Testing\MimeType;
use Illuminate\Support\Facades\Storage;
use RahulHaque\Filepond\Contracts\UploaderInterface;
use RahulHaque\Filepond\Exceptions\InvalidChunkException;
use RahulHaque\Filepond\Models\Filepond;
use RahulHaque\Filepond\Utils\FilepondUtil;

class LocalUploadDriver implements UploaderInterface
{
    private $tempDisk;

    private $tempFolder;

    private $model;

    public function __construct()
    {
        $this->tempDisk = config('filepond.temp_disk', 'local');
        $this->tempFolder = config('filepond.temp_folder', 'filepond/temp');
        $this->model = config('filepond.model', Filepond::class);
    }

    public function initChunkUpload(Request $request): string
    {
        // Reject uploads exceeding the configured maximum file size
        FilepondUtil::assertMaxFileSize((int) $request->header('Upload-Length'));

        $filepond = $this->model::create([
            'filepath' => '',
            'filename' => '',
            'extension' => '',
            'mimetype' => '',
            'metadata' => FilepondUtil::getMetadata($request),
            'disk' => config('filepond.disk'),
            'created_by' => auth()->id(),
            'expires_at' => now()->addMinutes(config('filepond.expiration', 30)),
        ]);

        Storage::disk($this->tempDisk)->makeDirectory($this->tempFolder.DIRECTORY_SEPARATOR.$filepond->id);

        return FilepondUtil::makeFilepondId(['id' => $filepond->id]);
    }

    public function handleChunk(Request $request): int
    {
        $id = FilepondUtil::getFilepondIdFromRequest($request);
        $dir = Storage::disk($this->tempDisk)->path($this->tempFolder.DIRECTORY_SEPARATOR.$id);
        $tempFilePath = $dir.DIRECTORY_SEPARATOR.$id.'.temp';

        $contentLength = (int) $request->header('Content-Length');
        $uploadLength = (int) $request->header('Upload-Length');
        $uploadName = $request->header('Upload-Name');
        $uploadOffset = (int) $request->header('Upload-Offset');

        // If file is not found, filesize() will silently fail
        // returning false which will then be casted to int 0
        $uploadedSize = (int) @filesize($tempFilePath);

        $filepond = $this->model::findOrFail($id);

        // Only the owner of the upload can append chunks to it
        FilepondUtil::authorizeOwner($filepond);

        // If the upload is already finalized or expired, do not accept
        // any further chunks and report back the current offset
        if ($filepond->filepath !== '' || FilepondUtil::isExpired($filepond)) {
            return $uploadedSize;
        }

        // Validate and sanitize the file name early so malicious
        // values are rejected before any chunk is written to disk
        if ($uploadName !== null && $uploadName !== '') {
            $uploadName = FilepondUtil::sanitizeFilename($uploadName);
        }

        // Check if the received chunk is in correct order
        // If not, then return the offset to retry from
        if ($uploadOffset !== $uploadedSize) {
            return $uploadedSize;
        }

        // Reject chunks pushing the upload beyond the configured maximum file size
        if ($uploadLength > 0) {
            FilepondUtil::assertMaxFileSize($uploadLength);
        }

        if ($contentLength > 0) {
            FilepondUtil::assertMaxFileSize($uploadedSize + $contentLength);
        }

        $chunkFilePath = $dir.DIRECTORY_SEPARATOR.$uploadOffset.'.chunk';

        $lastWrittenChunk = file_put_contents($chunkFilePath, $request->getContent());
        // Check if chunk successfully written to disk
        // If not, then delete the chunk and exit
        if ($lastWrittenChunk === false || $lastWrittenChunk === 0 || $lastWrittenChunk !== $contentLength) {
            if (is_file($chunkFilePath)) {
                unlink($chunkFilePath);
            }
            throw new InvalidChunkException;
        }

        // If there is no error in saving chunk
        // then append the chunk to temp file
        $tempFile = fopen($tempFilePath, 'a+b');
        $chunkFile = fopen($chunkFilePath, 'rb');
        $lastMergedChunk = stream_copy_to_stream($chunkFile, $tempFile);
        fclose($tempFile);
        fclose($chunkFile);
        if (is_file($chunkFilePath)) {
            unlink($chunkFilePath);
        }

        // Check if chunk successfully merged to file
        // If not, then delete the corrupted file
        if ($lastMergedChunk === false || $lastMergedChunk === 0 || $lastWrittenChunk !== $lastMergedChunk) {
            if (is_file($tempFilePath)) {
                unlink($tempFilePath);
            }
            throw new InvalidChunkException;
        }

        $nextOffset = $uploadedSize + $lastWrittenChunk;

        if ($nextOffset === $uploadLength) {
            if ($uploadName === null || $uploadName === '') {
                throw new InvalidChunkException('Upload-Name header is required to finalize the upload.');
            }

            FilepondUtil::assertAllowedExtension(pathinfo($uploadName, PATHINFO_EXTENSION));

            $targetFilePath = $dir.DIRECTORY_SEPARATOR.$uploadName;

            // Defense in depth: the finalized file must never leave
            // the upload's dedicated temporary directory
            if (! str_starts_with($targetFilePath, $dir.DIRECTORY_SEPARATOR)) {
                throw new InvalidChunkException('Invalid file name received.');
            }

            rename($tempFilePath, $targetFilePath);

            $filepond->update([
                'filepath' => $this->tempFolder.DIRECTORY_SEPARATOR.$id.DIRECTORY_SEPARATOR.$uploadName,
                'filename' => $uploadName,
                'extension' => pathinfo($uploadName, PATHINFO_EXTENSION),
                'mimetype' => MimeType::from($uploadName),
                'expires_at' => now()->addMinutes(config('filepond.expiration', 30)),
            ]);
        }

        return $nextOffset;
    }

    public function calculateOffset(Request $request): int
    {
        $id = FilepondUtil::getFilepondIdFromRequest($request);
        $filepond = $this->model::findOrFail($id);

        // Only the owner of the upload can read its offset
        FilepondUtil::authorizeOwner($filepond);

        $filepath = Storage::disk($this->tempDisk)->path($this->tempFolder.DIRECTORY_SEPARATOR.$filepond->id.DIRECTORY_SEPARATOR.$filepond->id.'.temp');

        if (! is_file($filepath)) {
            return 0;
        }

        clearstatcache(true, $filepath);

        return filesize($filepath);
    }

    public function deleteFile(Request $request): bool
    {
        $id = FilepondUtil::getFilepondIdFromRequest($request);

        $filepond = $this->model::findOrFail($id);

        // Only the owner of the upload can delete it
        FilepondUtil::authorizeOwner($filepond);

        if (config('filepond.soft_delete', true)) {
            return $filepond->delete();
        }

        Storage::disk($this->tempDisk)->delete($filepond->filepath);
        Storage::disk($this->tempDisk)->deleteDirectory($this->tempFolder.DIRECTORY_SEPARATOR.$filepond->id);

        return $filepond->forceDelete();
    }
}
