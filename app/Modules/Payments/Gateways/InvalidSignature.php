<?php

namespace App\Modules\Payments\Gateways;

use RuntimeException;

/** A webhook whose signature does not match the academy's secret. */
class InvalidSignature extends RuntimeException {}
