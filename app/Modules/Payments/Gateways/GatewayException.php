<?php

namespace App\Modules\Payments\Gateways;

use RuntimeException;

/** The provider refused a call or could not be reached. The message is safe to show the academy. */
class GatewayException extends RuntimeException {}
