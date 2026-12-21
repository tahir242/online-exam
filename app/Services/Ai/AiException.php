<?php

namespace App\Services\Ai;

use RuntimeException;

/** A provider call failed. The message never contains credentials and may be shown to staff. */
class AiException extends RuntimeException {}
