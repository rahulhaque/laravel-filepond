# Changelog

All notable changes to `laravel-filepond` will be documented in this file.

## 11.5.8 - 2026-12-31

- Added `blocked_extensions` config to prevent finalizing chunks in temporary third party storage. ✨
- Restore route now serves only safe mimetypes with ownership and expiration check. ✨
- Ownership check now uses strings in case user modified the default migration to use UUID or ULID. ✨
- New test cases added to support above changes. 🧪

## 11.5.7 - 2026-12-25

- Added `max_chunk_combined_size` config to limit the total size of chunked uploads. ✨
- Path traversal via FilePond `Upload-Name` header fixed, malicious file names are now rejected. 🐛
- Chunked uploads can only be patched, resumed or reverted by the user who started them. 🐛
- Chunked uploads rejected with `413 Content Too Large` when exceeding `max_chunk_combined_size`. 🐛
- Already finalized and expired chunk uploads no longer accept further chunks. 🐛
- `InvalidChunkException` now renders as `400 Bad Request` response instead of `500 Internal Server Error`. 🐛
- Added `UnsupportedDiskException`, thrown instead of generic exception when `getFile()` is called with third party temporary storage. ✨
- New test cases added to support above changes. 🧪

## 11.5.6 - 2026-12-24

- Addressed Laravel HTTP request changes in latest 11.x release. 🐛
- Addressed Laravel storage path normalization changes in latest 11.x release. 🐛
- Local chunk upload performance improvement. 🚀
- New test cases added to support above changes. 🧪

## 11.5.5 - 2026-11-02

- Added `Filepond::field()->preview()` helper method to preview temporary uploads after form refresh. ✨
- Added `@filepondPreview()` blade directive, does the same as above with less boilerplate. ✨
- Restore route now streams file response instead of loading into memory. 🚀
- Restore route enforces `max_previewable_file_size` server-side. 🐛
- Restore route input validation and error handling improved. 🐛
- New test cases added to support above changes. 🧪

## 11.4.5 - 2026-04-11

- Support for [filepond-plugin-file-metadata](https://pqina.nl/filepond/docs/api/plugins/file-metadata/) added. ✨
- New method `Filepond::field()->getMetadata()` added. ✨
- Deprecated method from validation removed. 🧽
- Development environment moved to `serversideup/php`. 🐋
- New test cases added to support above changes. 🧪
- Filepond model `null` exception in rare cases fixed. 🐛
- Filepond migration proper indexing added. 📋
- Typo in database migration fixed. ✍️
- Experimental `getDataURL()` method removed. 🧹
- Unnecessary `pint.json` style removed. 🎨

## 11.3.5 - 2026-03-05

- Fail-safe expired files cleanup added. 🐛
- Filepond model null during upload in rare cases fixed. 🐛
- New test cases added to support above changes. 🧪

## 11.3.4 - 2025-10-14

- Added full chunk upload support for S3 storage. ✨
- Unsupported disk driver exception for `getFile()` method added. ✅
- New test cases updated to support above changes. 🧪

## 11.2.4 - 2025-07-16

- Added PHPDoc for IDE autocomplete support. 🚀

## 11.1.4 - 2025-05-08

- Fixed overriding the disk default visibility #75. 🐛

## 11.1.3 - 2025-03-23

- Mimetype added in fileinfo response. ✨

## 11.0.3 - 2025-02-26

- Introducing empty or corrupted chunk exception. 🥅
- Docker compose development image isolated. 🧑‍💻

## 11.0.2 - 2024-07-30

- Fixed large file processing in third party storage 🐛.
- Docker development environment isolated 🐳.
- Filepond disk test cases added ✅.

## 11.0.1 - 2024-07-10

- Fixed large file processing (out of memory exception) 🐛.

## 11.0.0 - 2024-03-15

- Laravel 11 support added. ✨
- Locked package version to Laravel 11. 🔒
