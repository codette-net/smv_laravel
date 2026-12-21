<?php

namespace App\Http\Controllers;

use App\Actions\CommercialMail\RecordCommercialNotification;
use App\Actions\Orders\CreateOrReuseVacancyOrder;
use App\Actions\Placements\AllocatePlacementCredit;
use App\Enums\AdvertisingPackage;
use App\Enums\ApplicationMode;
use App\Enums\CategoryType;
use App\Enums\ContactPurpose;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Http\Requests\SaveVacancyPlacementRequest;
use App\Http\Requests\SelectAdvertisingPackageRequest;
use App\Models\Category;
use App\Models\PlacementCredit;
use App\Models\Vacancy;
use App\Support\Commerce\PackageCatalogue;
use App\Support\Vacancies\VacancyCompensationInput;
use App\Support\Vacancies\VacancyDescription;
use App\Support\VacancyPlacementSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;

class EmployerVacancyController extends Controller
{
    /** @var array<string, CategoryType> */
    private const TAXONOMY_FIELDS = [
        'employment_type_category_id' => CategoryType::employment_type,
        'workplace_category_id' => CategoryType::workplace,
        'sector_category_id' => CategoryType::sector,
        'function_area_category_id' => CategoryType::function_area,
        'experience_category_id' => CategoryType::experience,
        'qualification_category_id' => CategoryType::qualification,
    ];

    public function index(PackageCatalogue $catalogue): View
    {
        return view('vacancy-placement.index', [
            'plans' => $catalogue->presentation(),
        ]);
    }

    public function selectPackage(
        SelectAdvertisingPackageRequest $request,
        VacancyPlacementSession $placement,
        PackageCatalogue $catalogue,
    ): RedirectResponse {
        $package = AdvertisingPackage::from($request->validated('package'));
        $catalogPackage = $catalogue->find($package);

        if ($catalogPackage === null || ! $catalogPackage->isAvailableForCheckout()) {
            return to_route('contact', [
                'reason' => ContactPurpose::Advertising->value,
                'package' => $package->value,
            ]);
        }

        $placement->rememberPackage($package);
        $placement->rememberIntendedDestination(route('vacancy-placement.create'));

        return $request->user() === null
            ? to_route('vacancy-placement.account')
            : to_route('vacancy-placement.create');
    }

    public function account(VacancyPlacementSession $placement): View|RedirectResponse
    {
        if ($placement->package() === null) {
            return to_route('vacancy-placement.index');
        }

        if (auth()->check()) {
            return to_route('vacancy-placement.create');
        }

        return view('vacancy-placement.account', ['package' => $placement->package()]);
    }

    public function create(VacancyPlacementSession $placement): View|RedirectResponse
    {
        $package = $placement->package();

        if ($package === null) {
            return to_route('vacancy-placement.index');
        }

        $companies = auth()->user()->companies()->orderBy('name')->get();

        if ($companies->isEmpty()) {
            return to_route('vacancy-placement.company.create');
        }

        Gate::authorize('create', Vacancy::class);

        return view('vacancy-placement.form', [
            'vacancy' => null,
            'package' => $package,
            'companies' => $companies,
            'taxonomyOptions' => $this->taxonomyOptions(),
            'selectedTaxonomy' => [],
            'descriptionValue' => null,
            'compensationInput' => app(VacancyCompensationInput::class)->forVacancy(null),
        ]);
    }

    public function store(
        SaveVacancyPlacementRequest $request,
        VacancyPlacementSession $placement,
    ): RedirectResponse {
        $package = $placement->package();

        if ($package === null || ! $package->entersPlacementFlow()) {
            return to_route('vacancy-placement.index');
        }

        Gate::authorize('create', Vacancy::class);

        $vacancy = DB::transaction(function () use ($request, $package): Vacancy {
            $vacancy = Vacancy::create($this->vacancyAttributes($request, [
                'status' => VacancyStatus::Draft,
                'source' => VacancySource::Manual,
                'placement_package' => $package,
                'is_featured' => false,
                'is_filled' => false,
                'published_at' => null,
                'expires_at' => null,
            ]));

            $this->syncTaxonomy($vacancy, $request->validated());
            $this->saveCover($vacancy, $request);

            return $vacancy;
        });

        return to_route('vacancy-placement.preview', $vacancy);
    }

    public function edit(Vacancy $vacancy): View
    {
        $this->authorizeOwnedDraft($vacancy);
        $vacancy->load('categories');

        return view('vacancy-placement.form', [
            'vacancy' => $vacancy,
            'package' => $vacancy->placement_package,
            'companies' => auth()->user()->companies()->orderBy('name')->get(),
            'taxonomyOptions' => $this->taxonomyOptions(),
            'selectedTaxonomy' => $this->selectedTaxonomy($vacancy),
            'descriptionValue' => $this->editableDescription($vacancy->description),
            'compensationInput' => app(VacancyCompensationInput::class)->forVacancy($vacancy),
        ]);
    }

    public function update(SaveVacancyPlacementRequest $request, Vacancy $vacancy): RedirectResponse
    {
        $this->authorizeOwnedDraft($vacancy);

        DB::transaction(function () use ($request, $vacancy): void {
            $vacancy = Vacancy::query()->lockForUpdate()->findOrFail($vacancy->id);
            $this->authorizeOwnedDraft($vacancy);
            $vacancy->update($this->vacancyAttributes($request));
            $this->syncTaxonomy($vacancy, $request->validated());
            $this->saveCover($vacancy, $request);
        });

        return to_route('vacancy-placement.preview', $vacancy);
    }

    public function preview(Vacancy $vacancy): View
    {
        $this->authorizeOwnedDraft($vacancy);
        $vacancy->load(['company.media', 'categories.parent']);

        return view('vacancy-placement.preview', [
            'vacancy' => $vacancy,
            'package' => $vacancy->placement_package,
            'descriptionHtml' => app(VacancyDescription::class)->sanitize($vacancy->description),
            'availableCredits' => PlacementCredit::query()
                ->available()
                ->where('company_id', $vacancy->company_id)
                ->where('product_code', $vacancy->placement_package?->value)
                ->orderBy('granted_at')
                ->get(),
        ]);
    }

    public function submit(
        Request $request,
        Vacancy $vacancy,
        VacancyPlacementSession $placement,
        CreateOrReuseVacancyOrder $createOrder,
        AllocatePlacementCredit $allocateCredit,
        RecordCommercialNotification $recordNotification,
    ): RedirectResponse {
        $this->authorizeOwnedDraft($vacancy);

        if ($request->filled('placement_credit_id')) {
            $credit = PlacementCredit::query()->findOrFail($request->integer('placement_credit_id'));

            try {
                DB::transaction(function () use ($request, $vacancy, $credit, $allocateCredit, $recordNotification): void {
                    $allocateCredit->execute($request->user(), $credit, $vacancy);
                    $vacancy->update([
                        'status' => VacancyStatus::Pending,
                        'published_at' => null,
                        'is_featured' => false,
                    ]);
                    $recordNotification->vacancySubmitted($vacancy->fresh());
                });
            } catch (\InvalidArgumentException $exception) {
                return back()->withErrors(['placement_credit_id' => $exception->getMessage()]);
            }

            $placement->clear();

            return to_route('vacancy-placement.success', $vacancy);
        }

        $order = DB::transaction(function () use ($vacancy, $createOrder, $recordNotification) {
            $order = $createOrder->execute(auth()->user(), $vacancy);
            $vacancy->update([
                'status' => VacancyStatus::Pending,
                'published_at' => null,
                'is_featured' => false,
            ]);
            $recordNotification->vacancySubmitted($vacancy->fresh());

            return $order;
        });

        $placement->clear();

        return to_route('account.orders.show', $order);
    }

    public function success(Vacancy $vacancy): View
    {
        Gate::authorize('view', $vacancy);
        abort_unless($vacancy->status === VacancyStatus::Pending, 404);

        return view('vacancy-placement.success', compact('vacancy'));
    }

    /** @param array<string, mixed> $protected */
    private function vacancyAttributes(SaveVacancyPlacementRequest $request, array $protected = []): array
    {
        $data = $request->validated();
        $mode = ApplicationMode::from($data['application_mode']);
        $vacancy = $request->route('vacancy');

        return [
            ...(isset($data['card_image_source']) ? ['card_image_source' => $data['card_image_source']] : []),
            'company_id' => $data['company_id'],
            'title' => $data['title'],
            'description' => $data['description'],
            'location' => $data['location'],
            'application_mode' => $mode,
            'application_email' => $mode === ApplicationMode::Email ? ($data['application_email'] ?? null) : null,
            'application_url' => $mode === ApplicationMode::External ? ($data['application_url'] ?? null) : null,
            ...app(VacancyCompensationInput::class)->attributes($data, $vacancy instanceof Vacancy ? $vacancy : null),
            // This form collects a date rather than an exact timestamp, so the
            // selected date is inclusive. Filament/import timestamps stay exact.
            'deadline_at' => filled($data['deadline_at'] ?? null)
                ? Carbon::parse($data['deadline_at'], config('app.timezone'))->endOfDay()
                : null,
            ...$protected,
        ];
    }

    /** @return array<string, array<int|string, string>> */
    private function taxonomyOptions(): array
    {
        return collect(self::TAXONOMY_FIELDS)
            ->mapWithKeys(fn (CategoryType $type, string $field): array => [
                $field => Category::query()
                    ->where('type', $type->value)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all(),
            ])
            ->all();
    }

    /** @return array<string, int> */
    private function selectedTaxonomy(Vacancy $vacancy): array
    {
        return collect(self::TAXONOMY_FIELDS)
            ->mapWithKeys(function (CategoryType $type, string $field) use ($vacancy): array {
                $category = $vacancy->categories->firstWhere('type', $type);

                return $category === null ? [] : [$field => $category->id];
            })
            ->all();
    }

    /** @param array<string, mixed> $data */
    private function syncTaxonomy(Vacancy $vacancy, array $data): void
    {
        $controlledTypes = array_map(fn (CategoryType $type): string => $type->value, self::TAXONOMY_FIELDS);
        $uncontrolled = $vacancy->categories()
            ->whereNotIn('type', $controlledTypes)
            ->pluck('categories.id');
        $selected = collect(array_keys(self::TAXONOMY_FIELDS))
            ->map(fn (string $field): mixed => $data[$field] ?? null)
            ->filter()
            ->map(fn (mixed $id): int => (int) $id);

        $vacancy->categories()->sync($uncontrolled->merge($selected)->unique()->all());
    }

    private function saveCover(Vacancy $vacancy, SaveVacancyPlacementRequest $request): void
    {
        if (! $request->hasFile('vacancy_cover')) {
            return;
        }

        // Save media last so a failed copy can roll back the draft and taxonomies.
        try {
            $vacancy->addMediaFromRequest('vacancy_cover')
                ->toMediaCollection(Vacancy::COVER_COLLECTION);
        } catch (FileCannotBeAdded $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'vacancy_cover' => 'De vacatureafbeelding kon niet worden opgeslagen. Probeer het opnieuw.',
            ]);
        }
    }

    private function authorizeOwnedDraft(Vacancy $vacancy): void
    {
        Gate::authorize('update', $vacancy);
        abort_unless($vacancy->status === VacancyStatus::Draft, 404);
    }

    private function editableDescription(string $description): string
    {
        return app(VacancyDescription::class)->sanitize($description);
    }
}
