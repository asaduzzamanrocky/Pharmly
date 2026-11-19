<?php

namespace App\Services\Messaging\Sms;

/** Trying again will not help (bad number, bad credentials, rejected sender, no balance). */
class SmsPermanentException extends \RuntimeException {}
