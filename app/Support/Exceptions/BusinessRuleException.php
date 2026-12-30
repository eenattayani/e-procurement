<?php

namespace App\Support\Exceptions;

use DomainException;

/** Pelanggaran aturan bisnis. Pesannya aman ditampilkan ke pengguna. */
class BusinessRuleException extends DomainException {}
