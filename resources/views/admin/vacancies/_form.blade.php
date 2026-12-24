{{-- Поля вакансії; кнопки збереження — у бічній панелі (create / edit), прив'язані до форми через form="vacancy-form". --}}
<div class="card mb-4">
    <div class="card-header fw-semibold">Основне</div>
    <div class="card-body">
        <div class="mb-3">
            <label class="form-label" for="v-title">Назва посади</label>
            <input type="text" id="v-title" name="title" class="form-control" value="{{ old('title', $vacancy->title) }}" required maxlength="255">
        </div>

        <div class="mb-3">
            <label class="form-label" for="v-slug">Адреса сторінки</label>
            @if ($vacancy->slugLocked())
                <div class="form-control bg-light text-muted">/career/{{ $vacancy->slug }}</div>
                <div class="form-text">Вакансію вже публікували, тому адреса не змінюється — інакше зламаються посилання, якими поділилися.</div>
            @else
                <div class="input-group">
                    <span class="input-group-text">/career/</span>
                    <input type="text" id="v-slug" name="slug" class="form-control" value="{{ old('slug', $vacancy->slug) }}" placeholder="створиться з назви" maxlength="255">
                </div>
                <div class="form-text">Латиницею, через дефіс. Після публікації не змінюється.</div>
            @endif
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="v-company">Компанія</label>
                <select id="v-company" name="company" class="form-select" required x-data x-on:change="$dispatch('company-changed', $event.target.value)">
                    @foreach (\App\Models\Vacancy::COMPANIES as $key => $label)
                        <option value="{{ $key }}" @selected(old('company', $vacancy->company ?? 'kan') === $key)>{{ $label }}{{ $key === 'kan' ? '' : ' (партнер)' }}</option>
                    @endforeach
                </select>
                <div class="form-text">У перемикачі на сайті вакансія буде під цією компанією.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="v-area">Сфера роботи</label>
                <input type="text" id="v-area" name="area" list="v-areas" class="form-control" value="{{ old('area', $vacancy->area) }}" required maxlength="100" autocomplete="off">
                <datalist id="v-areas">
                    @foreach ($areas as $area)
                        <option value="{{ $area }}"></option>
                    @endforeach
                </datalist>
                <div class="form-text">Кілька слів на картці вакансії: «Юридичний супровід», «Безпека».</div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="v-direction">Загальний напрям</label>
                <select id="v-direction" name="direction_id" class="form-select" required>
                    <option value="">Оберіть напрям</option>
                    @foreach ($directions as $direction)
                        <option value="{{ $direction->id }}" @selected((int) old('direction_id', $vacancy->direction_id) === $direction->id)>{{ $direction->name }}</option>
                    @endforeach
                </select>
                <div class="form-text">Список напрямів — у <a href="{{ route('admin.hr-settings.edit') }}">налаштуваннях HR</a>.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="v-type">Тип зайнятості</label>
                <select id="v-type" name="employment_type" class="form-select" required>
                    @foreach (\App\Models\Vacancy::EMPLOYMENT_TYPES as $key => $label)
                        <option value="{{ $key }}" @selected(old('employment_type', $vacancy->employment_type) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="v-experience">Досвід роботи</label>
                <select id="v-experience" name="experience" class="form-select">
                    <option value="">Не вказано</option>
                    @foreach (\App\Models\Vacancy::EXPERIENCE as $key => $label)
                        <option value="{{ $key }}" @selected(old('experience', $vacancy->experience) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <div class="form-text">Для фільтра на сайті. «Досвід потрібен» — якщо в тексті немає кількості років.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="v-project">Проєкт</label>
                <input type="text" id="v-project" name="project" class="form-control" value="{{ old('project', $vacancy->project) }}" maxlength="255">
                <div class="form-text">Необов’язково. Назва проєкту або «житловий проєкт у Києві», «новий девелоперський проєкт». Порожнє поле на сайті не показується.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="v-place">Місце роботи</label>
                <input type="text" id="v-place" name="place" class="form-control" value="{{ old('place', $vacancy->place) }}" maxlength="255">
                <div class="form-text">Якщо порожньо — «{{ \App\Models\Vacancy::DEFAULT_PLACE }}», для партнера — «{{ \App\Models\Vacancy::PARTNER_PLACE }}».</div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header fw-semibold">Картка у списку вакансій</div>
    <div class="card-body" x-data="{ n: {{ mb_strlen((string) old('summary', $vacancy->summary)) }} }">
        <div class="d-flex justify-content-between align-items-baseline">
            <label class="form-label" for="v-summary">Коротко для картки</label>
            <span class="small" :class="n > 300 ? 'text-danger fw-semibold' : 'text-muted'" x-text="n + ' / 300'"></span>
        </div>
        <textarea id="v-summary" name="summary" rows="3" class="form-control" required x-on:input="n = $event.target.value.length">{{ old('summary', $vacancy->summary) }}</textarea>
        <div class="form-text">1–2 речення, до 300 символів. Показується у списку вакансій і в пошуку Google.</div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header fw-semibold">Сторінка вакансії</div>
    <div class="card-body">
        <label class="form-label" for="v-about">Вступ</label>
        <textarea id="v-about" name="about" rows="6" class="form-control" required>{{ old('about', $vacancy->about) }}</textarea>
        <div class="form-text">Про компанію та роль. Новий абзац — з порожнього рядка.</div>
    </div>
</div>

@php
    // після помилки у формі — те, що було введено (рядок JSON), інакше — збережене
    $oldSections = old('sections');
    $sections = is_string($oldSections) ? json_decode($oldSections, true) : $oldSections;
    $sections ??= $vacancy->sections ?? [];
@endphp
<div x-data="vacancySections(@js($sections), @js(['kan' => \App\Models\Vacancy::KAN_SECTIONS, 'partner' => \App\Models\Vacancy::PARTNER_SECTIONS]))"
     x-on:company-changed.window="rename($event.detail)">
    <input type="hidden" name="sections" :value="json">
    <p class="small text-muted mb-3">
        Блоки сторінки — як у тексті вакансії: свої назви, свій порядок. Список із Word чи robota.ua можна вставити цілком:
        кожен рядок стане пунктом. Enter — наступний пункт, «Т» робить пункт підзаголовком.
    </p>

    <template x-for="(section, s) in sections" :key="section.key">
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex gap-2 align-items-start mb-3">
                    <input type="text" class="form-control fw-semibold" x-model="section.title" maxlength="150" placeholder="Назва блоку" :aria-label="'Назва блоку ' + (s + 1)">
                    <div class="btn-group" role="group">
                        <button type="button" class="btn btn-outline-secondary" title="Блок вище" x-on:click="swap(sections, s, -1)" :disabled="s === 0">↑</button>
                        <button type="button" class="btn btn-outline-secondary" title="Блок нижче" x-on:click="swap(sections, s, 1)" :disabled="s === sections.length - 1">↓</button>
                        <button type="button" class="btn btn-outline-danger" title="Видалити блок" x-on:click="removeSection(s)">×</button>
                    </div>
                </div>

                <div class="mb-3" x-show="section.showText">
                    <textarea rows="2" class="form-control" x-model="section.text" maxlength="2000" placeholder="Текст перед списком" :aria-label="'Текст перед списком, блок ' + (s + 1)"></textarea>
                </div>

                <div class="d-flex flex-column gap-2">
                    <template x-for="(row, i) in section.rows" :key="row.key">
                        <div class="d-flex gap-2 align-items-start">
                            <span class="pt-2 text-muted" style="width:1rem" x-text="row.h ? '' : '•'"></span>
                            <textarea rows="1" class="form-control" :class="row.h && 'fw-semibold'" style="resize:none;overflow:hidden" maxlength="500"
                                      :id="'row-' + row.key" x-model="row.text" :placeholder="row.h ? 'Підзаголовок' : 'Новий пункт'" :aria-label="row.h ? 'Підзаголовок' : 'Пункт'"
                                      x-init="$nextTick(() => resize($el))"
                                      x-on:input="resize($el)"
                                      x-on:keydown.enter.prevent="add(section, i)"
                                      x-on:keydown.backspace="if (row.text === '' && section.rows.length > 1) { $event.preventDefault(); remove(section, i, true) }"
                                      x-on:paste="paste($event, section, i)"></textarea>
                            <div class="btn-group" role="group">
                                <button type="button" class="btn btn-sm" :class="row.h ? 'btn-dark' : 'btn-outline-secondary'" title="Підзаголовок" :aria-pressed="row.h" x-on:click="row.h = !row.h">Т</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" title="Вгору" x-on:click="swap(section.rows, i, -1)" :disabled="i === 0">↑</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" title="Вниз" x-on:click="swap(section.rows, i, 1)" :disabled="i === section.rows.length - 1">↓</button>
                                <button type="button" class="btn btn-outline-danger btn-sm" title="Видалити пункт" x-on:click="remove(section, i)">×</button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-3 mt-3">
                    <button type="button" class="btn btn-outline-primary btn-sm" x-on:click="add(section, section.rows.length - 1)">+ Додати пункт</button>
                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" x-show="!section.showText" x-on:click="section.showText = true">+ Текст перед списком</button>
                    <label class="form-check small mb-0" x-show="!section.rows.some((r) => r.h)">
                        <input type="checkbox" class="form-check-input" x-model="section.chips"> Показати пункти тегами
                    </label>
                </div>
            </div>
        </div>
    </template>

    <button type="button" class="btn btn-outline-primary mb-4" x-on:click="addSection()">+ Додати блок</button>
</div>

<div class="card mb-4">
    <div class="card-body">
        <label class="form-label" for="v-outro">Завершальний рядок</label>
        <textarea id="v-outro" name="outro" rows="2" class="form-control" maxlength="1000">{{ old('outro', $vacancy->outro) }}</textarea>
        <div class="form-text">Необов’язково. Показується у виділеному блоці наприкінці сторінки.</div>
    </div>
</div>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('vacancySections', (initial, titles) => ({
            seq: 0,
            sections: [],
            init() {
                this.sections = initial.map((s) => this.makeSection(s));
                if (!this.sections.length) this.addSection();
            },
            makeRow(text = '', h = false) { return { key: ++this.seq, text: text ?? '', h }; },
            makeSection(s = {}) {
                const rows = (s.items ?? []).map((t) => this.makeRow(t));
                (s.groups ?? []).forEach((g) => rows.push(this.makeRow(g.title, true), ...(g.items ?? []).map((t) => this.makeRow(t))));
                return { key: ++this.seq, title: s.title ?? '', text: s.text ?? '', showText: !!s.text, chips: s.style === 'chips', rows: rows.length ? rows : [this.makeRow()] };
            },
            // те, що піде на сервер: пункти до першого підзаголовка — items, далі — groups
            get json() {
                return JSON.stringify(this.sections.map((s) => {
                    const items = [], groups = [];
                    s.rows.forEach((r) => {
                        if (r.h) groups.push({ title: r.text, items: [] });
                        else (groups.length ? groups[groups.length - 1].items : items).push(r.text);
                    });
                    return { title: s.title, text: s.text, style: s.chips && !groups.length ? 'chips' : null, items, groups };
                }));
            },
            // інша компанія: стандартні назви блоків змінюються на її власні, змінені вручну — ні
            rename(company) {
                const [from, to] = company === 'kan' ? [titles.partner, titles.kan] : [titles.kan, titles.partner];
                this.sections.forEach((s) => { const i = from.indexOf(s.title); if (i >= 0) s.title = to[i]; });
            },
            resize(el) { el.style.height = 'auto'; el.style.height = el.scrollHeight + 'px'; },
            focus(row) {
                this.$nextTick(() => { const el = document.getElementById('row-' + row.key); if (el) { el.focus(); this.resize(el); } });
            },
            addSection() { this.sections.push(this.makeSection()); },
            removeSection(s) {
                if (this.sections[s].rows.some((r) => r.text.trim()) && !confirm('Видалити блок разом із пунктами?')) return;
                this.sections.splice(s, 1);
                if (!this.sections.length) this.addSection();
            },
            add(section, after) {
                section.rows.splice(after + 1, 0, this.makeRow());
                this.focus(section.rows[after + 1]);
            },
            remove(section, i, focusPrev = false) {
                if (section.rows.length === 1) { section.rows[0].text = ''; section.rows[0].h = false; return; }
                section.rows.splice(i, 1);
                if (focusPrev) this.focus(section.rows[Math.max(0, i - 1)]);
            },
            swap(list, i, d) {
                const j = i + d;
                if (j < 0 || j >= list.length) return;
                list.splice(j, 0, list.splice(i, 1)[0]);
            },
            // вставка кількох рядків (з Word, Notion, Google Docs) розбивається на окремі пункти
            paste(e, section, i) {
                const text = (e.clipboardData || window.clipboardData).getData('text');
                if (!/\r?\n/.test(text.trim())) return;
                e.preventDefault();
                const parts = text.split(/\r?\n/)
                    .map((l) => l.replace(/^\s*[•\-—–*·▪●]\s*/, '').replace(/^\s*\d+[.)]\s+/, '').trim())
                    .filter(Boolean);
                if (!parts.length) return;
                if (section.rows[i].text.trim() === '') section.rows[i].text = parts.shift();
                section.rows.splice(i + 1, 0, ...parts.map((t) => this.makeRow(t)));
                this.$nextTick(() => section.rows.forEach((r) => { const el = document.getElementById('row-' + r.key); if (el) this.resize(el); }));
            },
        }));
    });
</script>
