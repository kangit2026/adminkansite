<?php

namespace Database\Seeders;

use App\Models\CareerDirection;
use App\Models\Vacancy;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Вакансії, які зараз на сайті (kan-site-v2, content/career/jobs.ts), — data/career_vacancies.json.
 * Повторний запуск безпечний: вакансію, яку хоч раз зберегли в адмінці (updated_by), не чіпаємо; решту
 * оновлюємо текстом із файлу. «closed» — вакансії, яких на сайті вже немає: закриваємо, відгуки лишаються.
 */
class CareerVacancySeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(file_get_contents(__DIR__.'/data/career_vacancies.json'), true);

        $directions = [];
        foreach ($data['directions'] as $row) {
            $directions[$row['name']] = CareerDirection::firstOrCreate(
                ['name' => $row['name']],
                ['sort_order' => $row['sort_order']],
            );
        }

        foreach ($data['vacancies'] as $row) {
            $vacancy = Vacancy::firstOrNew(['slug' => $row['slug']]);
            if ($vacancy->updated_by) {
                continue;
            }

            $vacancy->fill([
                'title' => $row['title'],
                'company' => $row['company'],
                'direction_id' => $directions[$row['direction']]->id,
                'area' => $row['area'],
                'project' => $row['project'],
                'employment_type' => $row['employment_type'],
                'experience' => $row['experience'] ?? null,
                'place' => $row['place'],
                'summary' => $row['summary'],
                'about' => $row['about'],
                'sections' => $row['sections'],
                'outro' => $row['outro'],
            ]);
            if (! $vacancy->exists) {
                $vacancy->status = 'active';
            }
            $vacancy->published_at = Carbon::parse($row['published_at'])->setTime(9, 0);
            $vacancy->save();
        }

        Vacancy::whereIn('slug', $data['closed'])->where('status', 'active')->whereNull('updated_by')
            ->update(['status' => 'closed', 'closed_at' => now()]);
    }
}
