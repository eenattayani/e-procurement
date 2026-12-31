<?php

namespace App\Domain\Performance\Policies;

use App\Domain\Administration\Policies\ConfigurationPolicy;

/** Bobot berlaku untuk seluruh perusahaan, sehingga diatur administrator seperti matriks persetujuan. */
class PerformanceCriterionPolicy extends ConfigurationPolicy {}
