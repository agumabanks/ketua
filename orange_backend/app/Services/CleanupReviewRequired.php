<?php

namespace App\Services;

/** A sanitized, non-retryable outcome. Never include a UID or raw provider text. */
final class CleanupReviewRequired extends \RuntimeException
{
}
