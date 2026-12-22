<?php

namespace App\Features;

use App\Support\AbstractFeatureFlag;

class DuplicateProjectsFeature extends AbstractFeatureFlag
{
    public function resolve(mixed $scope): mixed
    {
        return false;
    }
}
