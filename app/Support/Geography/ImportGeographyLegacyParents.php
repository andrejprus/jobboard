<?php

namespace App\Support\Geography;

use App\Actions\Geography\ImportGeographyLegacyParents;

// The historical geography migration still resolves this class name.
class_alias(ImportGeographyLegacyParents::class, __NAMESPACE__.'\\ImportGeographyLegacyParents');
