<?php

namespace App\Modules\Billing\Exceptions;

use RuntimeException;

/** A billing action that cannot be done, with a message for the person. */
class BillingError extends RuntimeException {}
