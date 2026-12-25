<?php

declare(strict_types=1);

namespace RahulHaque\Filepond\Exceptions;

use Exception;

class UnsupportedDiskException extends Exception
{
    protected $message = 'The given disk driver is not supported for this operation.';
}
