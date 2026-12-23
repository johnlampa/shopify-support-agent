<?php

namespace App\Exceptions;

use RuntimeException;

/** The store understood the request and said no. Trying again will not help. */
class StoreRejected extends RuntimeException {}
