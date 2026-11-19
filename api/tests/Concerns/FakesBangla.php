<?php

namespace Tests\Concerns;

/** Puts test-only Bangla lines (lang/bn.json style: English text as the key) into the translator. The real lang/bn.json is not touched. */
trait FakesBangla
{
    protected function bangla(array $lines): void
    {
        app('translator')->setLoaded(['*' => ['*' => ['bn' => $lines]]]);
    }
}
