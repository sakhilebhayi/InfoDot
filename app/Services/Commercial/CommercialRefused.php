<?php

namespace App\Services\Commercial;

use RuntimeException;

/** A change of commercial mode that was refused, with the sentence the administrator sees. */
class CommercialRefused extends RuntimeException {}
