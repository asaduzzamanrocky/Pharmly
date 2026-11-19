<?php

namespace App\Services\Messaging\Sms;

/** MESSAGE_DRIVER=sms but no gateway is configured / written yet. */
class SmsNotConfigured extends \RuntimeException {}
