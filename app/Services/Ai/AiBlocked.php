<?php

namespace App\Services\Ai;

use RuntimeException;

/** AI was not run: switched off, or a limit or spending cap was reached. The message is safe to show. */
class AiBlocked extends RuntimeException
{
}
