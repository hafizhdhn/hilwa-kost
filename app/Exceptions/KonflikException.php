<?php

namespace App\Exceptions;

use RuntimeException;

/** HTTP 409 KONFLIK: status tidak sesuai, mis. membayar tagihan Dibatalkan atau kamar tujuan penuh. */
class KonflikException extends RuntimeException {}
