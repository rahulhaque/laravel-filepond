<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | FilePond Permanent Disk
    |--------------------------------------------------------------------------
    |
    | Set the FilePond default disk to be used for permanent file storage.
    |
    */
    'disk' => env('FILEPOND_DISK', 'public'),

    /*
    |--------------------------------------------------------------------------
    | FilePond Temporary Disk
    |--------------------------------------------------------------------------
    |
    | Set the FilePond temporary disk and folder name to be used for temporary
    | storage. This disk will be used for temporary file storage and cleared
    | upon running the "artisan filepond:clear" command. It is recommended to
    | use local disk for temporary storage when you want to take advantage of
    | controller level validation. File validation from third party storage is
    | not yet supported. However, global 'validation_rules' defined in this
    | config will work fine.
    |
    */
    'temp_disk' => 'local',
    'temp_folder' => 'filepond/temp',

    /*
    |--------------------------------------------------------------------------
    | FilePond Routes Middleware
    |--------------------------------------------------------------------------
    |
    | Default middleware for FilePond routes.
    |
    */
    'middleware' => [
        'web', 'auth',
    ],

    /*
    |--------------------------------------------------------------------------
    | Soft Delete FilePond Model
    |--------------------------------------------------------------------------
    |
    | Determine whether to enable or disable soft delete in FilePond model.
    |
    */
    'soft_delete' => true,

    /*
    |--------------------------------------------------------------------------
    | File Delete After (Minutes)
    |--------------------------------------------------------------------------
    |
    | Set the minutes after which the FilePond temporary storage files will be
    | deleted while running 'artisan filepond:clear' command.
    |
    */
    'expiration' => 60,

    /*
    |--------------------------------------------------------------------------
    | FilePond Controller
    |--------------------------------------------------------------------------
    |
    | FilePond controller determines how the requests from FilePond library is
    | processed.
    |
    */
    'controller' => RahulHaque\Filepond\Http\Controllers\FilepondController::class,

    /*
    |--------------------------------------------------------------------------
    | FilePond Model
    |--------------------------------------------------------------------------
    |
    | Set the filepond model to be used by the package. Make sure you extend
    | the custom model with "RahulHaque\Filepond\Models\Filepond" model.
    |
    */
    'model' => RahulHaque\Filepond\Models\Filepond::class,

    /*
    |--------------------------------------------------------------------------
    | Global Validation Rules
    |--------------------------------------------------------------------------
    |
    | Set the default validation for filepond's ./process route. In other words
    | temporary file upload validation. This will not stop combined chunk size.
    | To set restriction on combined file size, see `max_chunk_combined_size`.
    |
    */
    'validation_rules' => [
        'required',
        'file',
        'max:5000',
    ],

    /*
    |--------------------------------------------------------------------------
    | FilePond Server Paths
    |--------------------------------------------------------------------------
    |
    | Configure url for each of the FilePond actions.
    | See details - https://pqina.nl/filepond/docs/patterns/api/server/
    |
    */
    'server' => [
        'url' => env('FILEPOND_URL', '/filepond'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Max Previewable File Size (Kilobytes)
    |--------------------------------------------------------------------------
    |
    | Maximum file size in kilobytes allowed to be previewed in Filepond.
    |
    | Files exceeding this limit will automatically fall back to 'local'
    | file mode, displaying only the file name and size in the UI.
    |
    */
    'max_previewable_file_size' => env('FILEPOND_MAX_PREVIEWABLE_FILE_SIZE', 5000),

    /*
    |--------------------------------------------------------------------------
    | Blocked File Extensions
    |--------------------------------------------------------------------------
    |
    | File extensions that must never reach the permanent disk.
    |
    | When a chunked upload is finalized, `Rule::filepond($rules)` will
    | validate the temporary file before moving or copying it to disk.
    | While using third party disk as temprary storage, this will
    | guard any suspicious files to be stored in the server.
    |
    | Set this to null to disable the check entirely.
    |
    */
    'blocked_extensions' => [
        'php*', 'phtml', 'phar', 'asp', 'aspx', 'jsp',
        'jspx', 'cgi', 'pl', 'py', 'sh', 'htaccess',
    ],

    /*
    |--------------------------------------------------------------------------
    | Max Chunk Combined Size (Kilobytes)
    |--------------------------------------------------------------------------
    |
    | Maximum combined size in kilobytes allowed for chunked uploads.
    | The limit is enforced against the FilePond "Upload-Length" header
    | as well as the cumulative size of the received chunks.
    |
    | Set this to null to disable the limit.
    |
    */
    'max_chunk_combined_size' => env('FILEPOND_MAX_CHUNK_COMBINED_SIZE', null),
];
