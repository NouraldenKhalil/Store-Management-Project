<?php

namespace App\Exceptions;

class NotAvailableDeleteException extends \Exception
{
    public function __construct($message) {
        parent::__construct($message);
    }
}
