<?php

declare(strict_types=1);

namespace App\Identity\Exceptions;

use RuntimeException;

final class ImpersonationNotAllowedException extends RuntimeException {}
