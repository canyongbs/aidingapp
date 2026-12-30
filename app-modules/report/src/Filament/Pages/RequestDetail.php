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

namespace AidingApp\Report\Filament\Pages;

use AidingApp\Report\Enums\ReportAccessKey;
use AidingApp\Report\Filament\Schemas\RequestDetailInfolist;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use App\Enums\Feature;
use App\Enums\ReportLibraryNavigationGroup;
use App\Filament\Clusters\ReportLibrary;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * @property-read ?ServiceRequest $serviceRequest
 * @property-read Schema $requestDetailInfolist
 * @property-read Schema $searchForm
 */
class RequestDetail extends Page
{
    #[Url(as: 'number', history: true)]
    public ?string $serviceRequestNumber = null;

    #[Locked]
    public int $visibleUpdatesLimit = 50;

    protected static ?string $cluster = ReportLibrary::class;

    protected static string | UnitEnum | null $navigationGroup = ReportLibraryNavigationGroup::ServiceDesk;

    protected static ?string $navigationLabel = 'Request Detail';

    protected static ?string $title = 'Request Detail';

    protected static ?string $slug = 'request-detail';

    protected static ?int $navigationSort = 11;

    protected static string | BackedEnum | null $navigationIcon = '';

    protected string $view = 'report::filament.pages.request-detail';

    public static function canAccess(): bool
    {
        if (! Gate::check(Feature::ServiceManagement->getGateName())) {
            return false;
        }

        $user = auth()->user();

        return $user instanceof User
            && (ReportAccessKey::fromPageClass(static::class)?->userCanAccess($user) ?? false);
    }

    #[Computed]
    public function serviceRequest(): ?ServiceRequest
    {
        $number = trim((string) $this->serviceRequestNumber);

        if ($number === '') {
            return null;
        }

        return ServiceRequest::query()
            ->whereIn('service_request_number', [$number, Str::upper($number)])
            ->first();
    }

    public function updatedServiceRequestNumber(): void
    {
        unset($this->serviceRequest);

        $this->visibleUpdatesLimit = 50;
    }

    public function searchForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    TextInput::make('serviceRequestNumber')
                        ->label('Service Request #')
                        ->placeholder('Enter a service request number')
                        ->suffixAction(
                            Action::make('search')
                                ->label('Search')
                                ->icon(Heroicon::MagnifyingGlass)
                                ->action('search')
                        ),
                ]),
        ]);
    }

    public function requestDetailInfolist(Schema $schema): Schema
    {
        return $schema
            ->record(fn (): ?ServiceRequest => $this->serviceRequest)
            ->components(fn (): array => $this->serviceRequest ? RequestDetailInfolist::components() : []);
    }

    // Submitting only has to sync the deferred input value.
    public function search(): void {}

    public function loadEarlierUpdates(): void
    {
        $this->visibleUpdatesLimit += 50;
    }
}
