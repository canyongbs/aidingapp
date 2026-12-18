<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Aiding App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    <https://www.canyongbs.com> or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
*/

namespace AidingApp\Portal\Settings\SettingsProperties;

use App\Models\SettingsPropertyWithMedia;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class PortalSettingsProperty extends SettingsPropertyWithMedia
{
    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('portal_favicon')
            ->performOnCollections('portal_favicon')
            ->format('png')
            ->height(512)
            ->width(512);

        $this->addMediaConversion('organization_image')
            ->performOnCollections('organization_image')
            ->keepOriginalImageFormat()
            ->fit(Fit::Max, 2560, 2560);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('portal_favicon')
            ->singleFile()
            ->acceptsMimeTypes([
                'image/png',
                'image/jpeg',
                'image/ico',
                'image/webp',
                'image/jpg',
                'image/svg',
            ]);

        $this->addMediaCollection('logo')
            ->singleFile()
            ->acceptsMimeTypes([
                'image/png',
                'image/jpeg',
                'image/webp',
                'image/jpg',
                'image/svg',
            ]);

        $this->addMediaCollection('organization_image')
            ->singleFile()
            ->acceptsMimeTypes([
                'image/png',
                'image/jpeg',
                'image/webp',
                'image/jpg',
            ]);
    }
}
