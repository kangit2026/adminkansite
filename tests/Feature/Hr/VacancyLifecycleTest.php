<?php

namespace Tests\Feature\Hr;

use App\Models\Vacancy;
use Database\Seeders\CareerVacancySeeder;
use Illuminate\Support\Facades\Http;

class VacancyLifecycleTest extends HrTestCase
{
    public function test_draft_is_not_on_the_site(): void
    {
        $this->actingAs($this->userWithRole('hr'))
            ->post('/admin/vacancies', $this->vacancyForm(['action' => 'draft']))
            ->assertSessionHasNoErrors();

        $vacancy = Vacancy::sole();
        $this->assertSame('draft', $vacancy->status);
        $this->assertSame('holovnyi-konstruktor-sluzhba-zamovnyka', $vacancy->slug);
        // маркери й порожні рядки прибрано
        $this->assertEquals([
            ['title' => 'Що потрібно робити', 'items' => ['Перевіряти документацію', 'Ставити завдання проєктувальникам']],
            ['title' => 'Ми пропонуємо', 'groups' => [['title' => 'Умови', 'items' => ['Офіс на Печерську']]]],
        ], $vacancy->sections);
        $this->assertNull($vacancy->project);

        $this->getJson('/api/career/jobs')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/career/jobs/'.$vacancy->slug)->assertNotFound();
    }

    public function test_publish_close_and_reopen(): void
    {
        $hr = $this->userWithRole('hr');
        $vacancy = $this->vacancy(['status' => 'draft', 'published_at' => null]);
        $this->candidate(['vacancy_id' => $vacancy->id, 'vacancy_title' => $vacancy->title]);

        $this->actingAs($hr)->post("/admin/vacancies/{$vacancy->id}/publish")->assertSessionHas('status', 'Вакансію опубліковано.');
        $this->getJson('/api/career/jobs')->assertJsonPath('data.0.slug', $vacancy->slug);
        $this->getJson('/api/career/jobs/'.$vacancy->slug)
            ->assertOk()
            ->assertJsonPath('data.about', ['Перший абзац.', 'Другий абзац.'])
            ->assertJsonPath('data.place', Vacancy::DEFAULT_PLACE);

        $this->actingAs($hr)->post("/admin/vacancies/{$vacancy->id}/close");
        $this->getJson('/api/career/jobs')->assertJsonCount(0, 'data');
        $this->getJson('/api/career/jobs/'.$vacancy->slug)->assertStatus(410);
        $this->assertSame(1, $vacancy->candidates()->count());

        $this->travel(2)->days();
        $this->actingAs($hr)->post("/admin/vacancies/{$vacancy->id}/reopen");
        $vacancy->refresh();
        $this->assertSame('active', $vacancy->status);
        $this->assertTrue($vacancy->published_at->isToday());
        $this->getJson('/api/career/jobs/'.$vacancy->slug)->assertOk();
    }

    public function test_experience_is_optional_and_goes_to_the_site(): void
    {
        $vacancy = $this->vacancy();
        $this->actingAs($this->userWithRole('hr'));
        $this->getJson('/api/career/jobs')->assertJsonPath('data.0.experience', null);

        $this->put("/admin/vacancies/{$vacancy->id}", $this->vacancyForm(['experience' => 'y2']))->assertSessionHasNoErrors();
        $this->getJson('/api/career/jobs')->assertJsonPath('data.0.experience', ['key' => 'y2', 'label' => 'Від 2 років']);
        $this->get("/admin/vacancies/{$vacancy->id}/edit")->assertOk()->assertSee('value="y2" selected', false);

        $this->put("/admin/vacancies/{$vacancy->id}", $this->vacancyForm(['experience' => 'y9']))->assertSessionHasErrors('experience');
        $this->put("/admin/vacancies/{$vacancy->id}", $this->vacancyForm(['experience' => '']))->assertSessionHasNoErrors();
        $this->assertNull($vacancy->refresh()->experience);
    }

    public function test_slug_does_not_change_after_publishing(): void
    {
        $vacancy = $this->vacancy();

        $this->actingAs($this->userWithRole('hr'))
            ->put("/admin/vacancies/{$vacancy->id}", $this->vacancyForm(['title' => 'Нова назва', 'slug' => 'new-slug']))
            ->assertSessionHasNoErrors();

        $vacancy->refresh();
        $this->assertSame('Нова назва', $vacancy->title);
        $this->assertSame('inzhener-heodezyst', $vacancy->slug);
    }

    public function test_only_empty_draft_can_be_deleted(): void
    {
        $hr = $this->userWithRole('hr');
        $active = $this->vacancy();
        $draft = $this->vacancy(['slug' => 'draft', 'status' => 'draft', 'published_at' => null]);

        $this->actingAs($hr)->delete("/admin/vacancies/{$active->id}")->assertSessionHasErrors('vacancy');
        $this->actingAs($hr)->delete("/admin/vacancies/{$draft->id}")->assertRedirect(route('admin.vacancies.index'));

        $this->assertModelExists($active);
        $this->assertModelMissing($draft);
    }

    public function test_validation_messages_are_ukrainian(): void
    {
        $this->actingAs($this->userWithRole('hr'))
            ->post('/admin/vacancies', $this->vacancyForm(['title' => '', 'summary' => str_repeat('а', 301)]))
            ->assertSessionHasErrors([
                'title' => 'Заповніть поле «Назва посади».',
                'summary' => 'Поле «Коротко для картки» задовге — до 300 символів.',
            ]);
    }

    public function test_site_is_asked_to_refresh_career_pages(): void
    {
        config(['services.site.revalidate_url' => 'https://site.test/api/revalidate', 'services.site.revalidate_secret' => 'token']);
        Http::fake();
        $vacancy = $this->vacancy();

        $this->actingAs($this->userWithRole('hr'))->post("/admin/vacancies/{$vacancy->id}/close");

        Http::assertSent(fn ($request) => $request->url() === 'https://site.test/api/revalidate'
            && $request->hasHeader('Authorization', 'Bearer token')
            && $request['paths'] === ['/career', '/career/vacancies', '/career/inzhener-heodezyst']);
    }

    public function test_partner_vacancy_has_its_company_and_place(): void
    {
        $hr = $this->userWithRole('hr');
        $this->vacancy();
        $this->actingAs($hr)
            ->post('/admin/vacancies', $this->vacancyForm(['company' => 'facility', 'title' => 'Сантехнік', 'action' => 'publish']))
            ->assertSessionHasNoErrors();

        $this->getJson('/api/career/jobs/santekhnik')->assertOk()
            ->assertJsonPath('data.company', ['id' => 'facility', 'name' => 'Експлуатуюча компанія', 'partner' => true])
            ->assertJsonPath('data.place', Vacancy::PARTNER_PLACE)
            ->assertJsonPath('data.sections.0.title', 'Що потрібно робити');

        $this->actingAs($hr)->get('/admin/vacancies?company=facility')->assertOk()
            ->assertSee('Сантехнік')->assertDontSee('Інженер-геодезист');
        $this->actingAs($hr)->get('/admin/vacancies/create?company=facility')->assertOk()
            ->assertViewHas('vacancy', fn (Vacancy $v) => array_column($v->sections, 'title') === Vacancy::PARTNER_SECTIONS);
        $this->actingAs($hr)->post('/admin/vacancies', $this->vacancyForm(['company' => 'nope']))->assertSessionHasErrors('company');
    }

    public function test_a_page_needs_a_named_block_with_text(): void
    {
        $this->actingAs($this->userWithRole('hr'));
        $this->post('/admin/vacancies', $this->vacancyForm(['sections' => '[{"title":"Порожній","items":[""]}]']))
            ->assertSessionHasErrors(['sections' => 'Додайте хоча б один блок із пунктами.']);
        $this->post('/admin/vacancies', $this->vacancyForm(['sections' => '[{"title":"","items":["Пункт"]}]']))
            ->assertSessionHasErrors(['sections' => 'Дайте назву кожному блоку, у якому є текст.']);
        $this->post('/admin/vacancies', $this->vacancyForm(['sections' => 'не json']))->assertSessionHasErrors('sections');
        $this->assertSame(0, Vacancy::count());
    }

    public function test_seeder_brings_the_site_vacancies_and_keeps_hr_edits(): void
    {
        $hr = $this->userWithRole('hr');
        $this->vacancy(['slug' => 'cost-estimator']);
        $this->vacancy(['slug' => 'legal-counsel', 'title' => 'Правка HR', 'updated_by' => $hr->id]);
        $this->vacancy(['slug' => 'electrician', 'title' => 'Стара назва']);

        $this->seed(CareerVacancySeeder::class);
        $this->seed(CareerVacancySeeder::class);

        $this->assertSame(48, Vacancy::count());
        $this->assertSame('closed', Vacancy::firstWhere('slug', 'cost-estimator')->status);
        $this->assertSame('Правка HR', Vacancy::firstWhere('slug', 'legal-counsel')->title);
        $this->assertSame('Електрик', Vacancy::firstWhere('slug', 'electrician')->title);
        $this->assertSame('y1', Vacancy::firstWhere('slug', 'mason')->experience);
        $this->assertSame(
            ['construction' => 20, 'design' => 9, 'facility' => 16, 'kan' => 2],
            Vacancy::active()->selectRaw('company, count(*) as n')->groupBy('company')->orderBy('company')->pluck('n', 'company')->all(),
        );
        // форма відкривається з підзаголовками й тегами
        $this->actingAs($hr)->get('/admin/vacancies/'.Vacancy::firstWhere('slug', 'tender-manager-engineering')->id.'/edit')->assertOk();
    }
}
