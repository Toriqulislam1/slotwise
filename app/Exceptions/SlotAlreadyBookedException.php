<?php

namespace App\Exceptions;

use Exception;

class SlotAlreadyBookedException extends Exception
{
    protected $message = 'The selected appointment slot has already been booked or is no longer available. Please choose a different time slot.';
}
