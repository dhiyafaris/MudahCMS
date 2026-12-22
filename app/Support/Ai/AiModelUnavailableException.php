<?php

namespace App\Support\Ai;

use RuntimeException;

/** The provider doesn't have the chosen model (any more). */
final class AiModelUnavailableException extends RuntimeException {}
