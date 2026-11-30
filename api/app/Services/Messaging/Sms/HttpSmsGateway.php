<?php

namespace App\Services\Messaging\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

/**
 * The base for a provider's connector over HTTP. A subclass only says how the request is made and how an accepted answer is read; this class does
 * the part that is the same for every provider: network problems, 429 and 5xx are worth retrying (SmsTransientException), other 4xx are not
 * (SmsPermanentException), and no phone number, message or key ever goes into an error message. See docs/sms-connector.md.
 */
abstract class HttpSmsGateway implements SmsGateway
{
    /** Make the provider's request. @throws ConnectionException */
    abstract protected function request(SmsRequest $message): Response;

    /**
     * Read a 2xx answer: return the accepted message, or throw (many providers answer 200 with an error code in the body).
     *
     * @throws SmsTransientException|SmsPermanentException
     */
    abstract protected function accepted(Response $response, SmsRequest $message): SmsResult;

    public function send(SmsRequest $request): SmsResult
    {
        try {
            $response = $this->request($request);
        } catch (ConnectionException) {
            throw new SmsTransientException($this->name().': no answer');
        }
        if ($response->status() === 429 || $response->serverError()) {
            throw new SmsTransientException($this->name().': HTTP '.$response->status());
        }
        if (! $response->successful()) {
            throw new SmsPermanentException($this->name().': HTTP '.$response->status());
        }

        return $this->accepted($response, $request);
    }

    public function balance(): ?SmsBalance
    {
        return null;
    }
}
