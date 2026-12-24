<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/** Сторінка вакансії /career/<slug>: картка + тексти. @mixin \App\Models\Vacancy */
class VacancyDetailResource extends VacancyResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'about' => $this->aboutParagraphs(),
            'sections' => $this->sections ?? [],
            'outro' => $this->outro,
        ];
    }
}
