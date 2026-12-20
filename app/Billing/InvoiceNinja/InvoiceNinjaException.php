<?php

namespace App\Billing\InvoiceNinja;

use RuntimeException;

/** Intentionally does not carry request bodies, tokens, or customer records. */
class InvoiceNinjaException extends RuntimeException {}
