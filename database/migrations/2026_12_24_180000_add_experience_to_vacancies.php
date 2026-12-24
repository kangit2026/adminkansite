<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Досвід роботи у вакансії — для фільтра на сайті. Наявні вакансії заповнюються один раз тим, що сказано в їхніх
 * текстах; де про досвід не сказано, поле лишається порожнім.
 */
return new class extends Migration
{
    private const FROM_TEXT = [
        'none' => [
            'dispatcher',
            'security-administrator',
            'cleaner',
            'groundskeeper',
            'general-labourer',
        ],
        'required' => [
            'legal-counsel',
            'tender-manager-engineering',
            'chief-project-architect',
            'chief-project-engineer',
            'design-project-manager',
            'architect',
            'structural-design-engineer',
            'hvac-design-engineer',
            'plumbing-design-engineer',
            'interior-designer',
            '3d-visualizer',
            'facility-chief-engineer',
            'resident-relations-manager',
            'residential-complex-manager',
            'plumber',
            'pool-manager',
            'landscaping-manager',
            'tractor-driver',
            'facility-legal-counsel',
            'facility-accountant',
            'facility-hr-manager',
            'steel-pipe-welder',
            'electrical-installer',
            'construction-plumber',
            'procurement-manager',
            'construction-legal-counsel',
            'construction-economist',
            'inventory-accountant',
            'technical-department-engineer',
        ],
        'y1' => [
            'construction-foreman',
            'construction-site-electrician',
            'monolithic-concrete-worker',
            'mason',
        ],
        'y2' => [
            'construction-superintendent',
            'land-surveyor',
            'occupational-safety-engineer',
        ],
        'y3' => [
            'construction-complex-head',
            'site-section-head',
            'chief-power-engineer',
            'utility-networks-engineer',
        ],
    ];

    public function up(): void
    {
        Schema::table('vacancies', fn (Blueprint $table) => $table->string('experience', 20)->nullable()->after('employment_type'));

        foreach (self::FROM_TEXT as $experience => $slugs) {
            DB::table('vacancies')->whereIn('slug', $slugs)->update(['experience' => $experience]);
        }
    }

    public function down(): void
    {
        Schema::table('vacancies', fn (Blueprint $table) => $table->dropColumn('experience'));
    }
};
