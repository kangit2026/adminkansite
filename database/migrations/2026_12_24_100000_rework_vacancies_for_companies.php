<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Нова «Кар'єра» на сайті: вакансії KAN і трьох партнерів, сфера роботи на картці, текст вакансії —
 * довільні блоки, як їх пише HR, замість чотирьох фіксованих списків. Наявні списки переносяться у блоки.
 * Email кандидата більше не обов'язковий: у короткій формі сайту його немає.
 */
return new class extends Migration
{
    private const LISTS = [
        'tasks' => 'Чим ви займатиметеся',
        'requirements' => 'Що для нас важливо',
        'nice_to_have' => 'Буде перевагою',
        'offer' => 'Що ми пропонуємо',
    ];

    public function up(): void
    {
        Schema::table('vacancies', function (Blueprint $table) {
            $table->string('company', 20)->default('kan')->after('slug')->index();
            $table->string('area', 100)->nullable()->after('direction_id');
            // [{"title", "text"?, "style"?: "chips", "items"?: [], "groups"?: [{"title", "items": []}]}]
            $table->json('sections')->nullable()->after('about');
            $table->text('outro')->nullable()->after('sections');
        });

        foreach (DB::table('vacancies')->get() as $row) {
            $sections = [];
            foreach (self::LISTS as $field => $title) {
                if ($items = json_decode((string) $row->{$field}, true)) {
                    $sections[] = ['title' => $title, 'items' => $items];
                }
            }
            DB::table('vacancies')->where('id', $row->id)->update(['sections' => json_encode($sections, JSON_UNESCAPED_UNICODE)]);
        }

        Schema::table('vacancies', fn (Blueprint $table) => $table->dropColumn(array_keys(self::LISTS)));
        Schema::table('candidates', fn (Blueprint $table) => $table->string('email')->nullable()->change());
    }

    /** Назад — без втрати пунктів: блок із відомою назвою у свій список, решта — у «Чим ви займатиметеся». */
    public function down(): void
    {
        Schema::table('vacancies', function (Blueprint $table) {
            foreach (array_keys(self::LISTS) as $field) {
                $table->json($field)->nullable();
            }
        });

        foreach (DB::table('vacancies')->get() as $row) {
            $lists = array_fill_keys(array_keys(self::LISTS), []);
            foreach (json_decode((string) $row->sections, true) ?: [] as $section) {
                $field = array_search($section['title'], self::LISTS, true) ?: 'tasks';
                $items = $section['items'] ?? [];
                foreach ($section['groups'] ?? [] as $group) {
                    $items = [...$items, ...$group['items']];
                }
                $lists[$field] = [...$lists[$field], ...$items];
            }
            DB::table('vacancies')->where('id', $row->id)->update(array_map(fn ($l) => json_encode($l, JSON_UNESCAPED_UNICODE), $lists));
        }

        Schema::table('vacancies', fn (Blueprint $table) => $table->dropIndex(['company']));
        Schema::table('vacancies', fn (Blueprint $table) => $table->dropColumn(['company', 'area', 'sections', 'outro']));
        DB::table('candidates')->whereNull('email')->update(['email' => '']);
        Schema::table('candidates', fn (Blueprint $table) => $table->string('email')->nullable(false)->change());
    }
};
