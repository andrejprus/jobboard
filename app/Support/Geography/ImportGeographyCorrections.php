<?php

namespace App\Support\Geography;

use App\Actions\Geography\ImportGeographyCorrections;

// The historical geography migration still resolves this class name.
class_alias(ImportGeographyCorrections::class, __NAMESPACE__.'\\ImportGeographyCorrections');
