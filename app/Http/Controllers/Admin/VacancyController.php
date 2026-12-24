<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CareerDirection;
use App\Models\Vacancy;
use App\Services\SiteRevalidator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VacancyController extends Controller
{
    /** Активні вгорі, потім чернетки, закриті — у кінці. */
    private const STATUS_ORDER = "CASE status WHEN 'active' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END";

    public function __construct(private SiteRevalidator $site) {}

    public function index(Request $request)
    {
        $status = $request->query('status');
        $status = array_key_exists((string) $status, Vacancy::STATUSES) ? $status : null;

        $company = $request->query('company');
        $company = array_key_exists((string) $company, Vacancy::COMPANIES) ? $company : null;

        $vacancies = Vacancy::query()
            ->with('direction')
            ->withCount([
                'candidates',
                'candidates as new_candidates_count' => fn ($q) => $q->where('status', 'new'),
            ])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($company, fn ($q) => $q->where('company', $company))
            ->orderByRaw(self::STATUS_ORDER)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        // лічильники вкладок: статуси — у межах вибраної компанії, компанії — у межах вибраного статусу
        $counts = Vacancy::query()->when($company, fn ($q) => $q->where('company', $company))
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $companyCounts = Vacancy::query()->when($status, fn ($q) => $q->where('status', $status))
            ->selectRaw('company, count(*) as n')->groupBy('company')->pluck('n', 'company');

        return view('admin.vacancies.index', compact('vacancies', 'status', 'company', 'counts', 'companyCounts'));
    }

    public function create(Request $request)
    {
        $company = (string) $request->query('company');
        $vacancy = new Vacancy([
            'company' => array_key_exists($company, Vacancy::COMPANIES) ? $company : 'kan',
            'employment_type' => 'full_time',
            'status' => 'draft',
        ]);
        $titles = $vacancy->isPartner() ? Vacancy::PARTNER_SECTIONS : Vacancy::KAN_SECTIONS;
        $vacancy->sections = array_map(fn ($title) => ['title' => $title, 'items' => []], $titles);

        return view('admin.vacancies.create', ['vacancy' => $vacancy] + $this->formLists());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['slug'] = ($data['slug'] ?? null) ?: Vacancy::uniqueSlug($data['title']);
        $publish = $request->input('action') === 'publish';

        $vacancy = Vacancy::create($data + [
            'status' => $publish ? 'active' : 'draft',
            'published_at' => $publish ? now() : null,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        if ($publish) {
            $this->site->career($vacancy);
        }

        return redirect()
            ->route('admin.vacancies.edit', $vacancy)
            ->with('status', $publish ? 'Вакансію опубліковано.' : 'Чернетку збережено.');
    }

    public function edit(Vacancy $vacancy)
    {
        $vacancy->loadCount([
            'candidates',
            'candidates as new_candidates_count' => fn ($q) => $q->where('status', 'new'),
        ]);

        return view('admin.vacancies.edit', ['vacancy' => $vacancy] + $this->formLists());
    }

    /** Напрями для списку й сфери роботи, які вже є у вакансіях, — підказки до поля. */
    private function formLists(): array
    {
        return [
            'directions' => CareerDirection::ordered()->get(),
            'areas' => Vacancy::query()->whereNotNull('area')->distinct()->orderBy('area')->pluck('area'),
        ];
    }

    public function update(Request $request, Vacancy $vacancy)
    {
        $data = $this->validated($request, $vacancy);

        if ($vacancy->slugLocked()) {
            unset($data['slug']);
        } else {
            $data['slug'] = ($data['slug'] ?? null) ?: Vacancy::uniqueSlug($data['title'], $vacancy->id);
        }

        $vacancy->update($data + ['updated_by' => $request->user()->id]);

        if ($vacancy->status === 'active') {
            $this->site->career($vacancy);
        }

        return back()->with('status', 'Вакансію збережено.');
    }

    public function destroy(Vacancy $vacancy)
    {
        if ($vacancy->status !== 'draft' || $vacancy->candidates()->exists()) {
            return back()->withErrors(['vacancy' => 'Видалити можна лише чернетку без відгуків. Опубліковану вакансію закрийте.']);
        }

        $vacancy->delete();

        return redirect()->route('admin.vacancies.index')->with('status', 'Чернетку видалено.');
    }

    public function publish(Request $request, Vacancy $vacancy)
    {
        return $this->switchStatus($request, $vacancy, 'active', 'Вакансію опубліковано.');
    }

    public function close(Request $request, Vacancy $vacancy)
    {
        return $this->switchStatus($request, $vacancy, 'closed', 'Вакансію закрито. Відгуки збережено.');
    }

    public function reopen(Request $request, Vacancy $vacancy)
    {
        return $this->switchStatus($request, $vacancy, 'active', 'Вакансію знову опубліковано.');
    }

    private function switchStatus(Request $request, Vacancy $vacancy, string $status, string $message)
    {
        if ($vacancy->status !== $status) {
            $vacancy->update($status === 'active'
                // і перша публікація, і повторна — свіжа дата на сайті
                ? ['status' => 'active', 'published_at' => now(), 'closed_at' => null, 'updated_by' => $request->user()->id]
                : ['status' => 'closed', 'closed_at' => now(), 'updated_by' => $request->user()->id]);

            $this->site->career($vacancy);
        }

        return back()->with('status', $message);
    }

    private function validated(Request $request, ?Vacancy $vacancy = null): array
    {
        // редактор блоків надсилає їх одним полем JSON
        if (is_string($request->input('sections'))) {
            $request->merge(['sections' => json_decode($request->input('sections'), true) ?? []]);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('vacancies', 'slug')->ignore($vacancy?->id)],
            'company' => ['required', Rule::in(array_keys(Vacancy::COMPANIES))],
            'area' => ['required', 'string', 'max:100'],
            'direction_id' => ['required', 'integer', 'exists:career_directions,id'],
            'project' => ['nullable', 'string', 'max:255'],
            'employment_type' => ['required', Rule::in(array_keys(Vacancy::EMPLOYMENT_TYPES))],
            'experience' => ['nullable', Rule::in(array_keys(Vacancy::EXPERIENCE))],
            'place' => ['nullable', 'string', 'max:255'],
            'summary' => ['required', 'string', 'max:300'],
            'about' => ['required', 'string', 'max:5000'],
            'sections' => ['required', 'array', 'max:12'],
            'sections.*' => ['array'],
            'sections.*.title' => ['nullable', 'string', 'max:150'],
            'sections.*.text' => ['nullable', 'string', 'max:2000'],
            'sections.*.style' => ['nullable', Rule::in(['chips'])],
            'sections.*.items' => ['nullable', 'array', 'max:40'],
            'sections.*.items.*' => ['nullable', 'string', 'max:500'],
            'sections.*.groups' => ['nullable', 'array', 'max:12'],
            'sections.*.groups.*' => ['array'],
            'sections.*.groups.*.title' => ['nullable', 'string', 'max:150'],
            'sections.*.groups.*.items' => ['nullable', 'array', 'max:40'],
            'sections.*.groups.*.items.*' => ['nullable', 'string', 'max:500'],
            'outro' => ['nullable', 'string', 'max:1000'],
        ], [
            'required' => 'Заповніть поле «:attribute».',
            'sections.required' => 'Додайте хоча б один блок із пунктами.',
            'sections.max' => 'Забагато блоків — до :max.',
            'sections.*.title.max' => 'Назва блоку задовга — до :max символів.',
            'sections.*.items.max' => 'У блоці забагато пунктів — до :max.',
            'sections.*.items.*.max' => 'Пункт задовгий — до :max символів. Розбийте його на два.',
            'sections.*.groups.*.title.max' => 'Підзаголовок задовгий — до :max символів.',
            'sections.*.groups.*.items.max' => 'Під підзаголовком забагато пунктів — до :max.',
            'sections.*.groups.*.items.*.max' => 'Пункт задовгий — до :max символів. Розбийте його на два.',
            'max' => 'Поле «:attribute» задовге — до :max символів.',
            'slug.regex' => 'Адреса сторінки — лише малі латинські літери, цифри й дефіси.',
            'slug.unique' => 'Така адреса вже є в іншої вакансії.',
            'exists' => 'Оберіть напрям зі списку.',
            'in' => 'Оберіть значення зі списку.',
        ], [
            'title' => 'Назва посади',
            'slug' => 'Адреса сторінки',
            'company' => 'Компанія',
            'area' => 'Сфера роботи',
            'direction_id' => 'Напрям',
            'project' => 'Проєкт',
            'employment_type' => 'Тип зайнятості',
            'experience' => 'Досвід роботи',
            'place' => 'Місце роботи',
            'summary' => 'Коротко для картки',
            'about' => 'Коротко про роль',
            'sections' => 'Блоки сторінки',
            'outro' => 'Завершальний рядок',
        ]);

        $data['sections'] = $this->cleanSections($data['sections']);

        if (! $data['sections']) {
            throw ValidationException::withMessages(['sections' => 'Додайте хоча б один блок із пунктами.']);
        }

        return $data;
    }

    /** Порожні пункти й блоки прибираємо, маркери «•», «-», «—» на початку пунктів — теж. */
    private function cleanSections(array $sections): array
    {
        $clean = [];

        foreach ($sections as $section) {
            $title = trim((string) ($section['title'] ?? ''));
            $text = trim((string) ($section['text'] ?? ''));
            $items = $this->cleanItems($section['items'] ?? []);
            $groups = [];
            foreach ($section['groups'] ?? [] as $group) {
                $groupTitle = trim((string) ($group['title'] ?? ''));
                if ($groupItems = $this->cleanItems($group['items'] ?? [])) {
                    if ($groupTitle === '') {
                        $items = [...$items, ...$groupItems];
                    } else {
                        $groups[] = ['title' => $groupTitle, 'items' => $groupItems];
                    }
                }
            }

            if ($text === '' && ! $items && ! $groups) {
                continue;
            }
            if ($title === '') {
                throw ValidationException::withMessages(['sections' => 'Дайте назву кожному блоку, у якому є текст.']);
            }

            $clean[] = array_filter([
                'title' => $title,
                'text' => $text,
                'style' => ($section['style'] ?? null) === 'chips' && $items && ! $groups ? 'chips' : null,
                'items' => $items,
                'groups' => $groups,
            ]);
        }

        return $clean;
    }

    private function cleanItems(array $items): array
    {
        $lines = array_map(fn ($line) => trim(preg_replace('/^\s*[•\-—–*]\s*/u', '', (string) $line)), $items);

        return array_values(array_filter($lines, fn (string $line) => $line !== ''));
    }
}
