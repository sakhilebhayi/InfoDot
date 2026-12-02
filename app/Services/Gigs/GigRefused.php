<?php

namespace App\Services\Gigs;

use RuntimeException;

/** Something about a gig cannot be done now. The message is safe to show the person as it is. */
class GigRefused extends RuntimeException {}
