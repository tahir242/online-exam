@php
    use App\Models\Question;
    use App\Services\Ai\PaperBlueprint;
    use Illuminate\Support\Arr;
    $template = <<<'TEXT'
        Title: [title of the paper]
        Course and level: [course name, year or level]
        Time: [number] minutes

        Questions:
        - [number] multiple-choice questions, [number] mark each
        - [number] short questions, [number] marks each
        - [number] long questions, [number] marks each
        Difficulty: [number]% easy, [number]% medium, [number]% hard

        Questions per topic:
        - [Topic 1]: [number]
        - [Topic 2]: [number]

        Objectives: students should be able to
        - [objective]

        Syllabus or outline:
        - [chapter or unit, with the points it covers]

        Focus on: [what matters most, e.g. applying ideas to cases]
        Avoid: [what to leave out, e.g. trick questions, dates]
        Language and tone: [e.g. simple, formal English]
        TEXT;
    $example = <<<'TEXT'
        Title: Human Physiology Mid-term
        Course and level: Human Physiology, first year
        Time: 45 minutes

        Questions:
        - 10 multiple-choice questions, 1 mark each
        - 3 short questions, 2 marks each
        - 1 long question, 4 marks
        Difficulty: 30% easy, 50% medium, 20% hard

        Questions per topic:
        - Heart: 7
        - Kidney: 7

        Objectives: students should be able to
        - explain how the heart pumps blood
        - describe how the kidneys filter blood

        Syllabus or outline:
        - Heart: cardiac cycle, heart sounds, blood pressure
        - Kidney: nephron, filtration, reabsorption, hormones

        Focus on: understanding and short clinical cases
        Avoid: trick questions and rare diseases
        Language and tone: simple, formal English
        TEXT;
    $returned = old('sections') !== null;
    $row = ['type' => Question::TYPE_MCQ_SINGLE, 'count' => 10, 'marks' => 1, 'negative_marks' => 0, 'options' => 4];
    $state = [
        'step' => $returned ? 2 : 1,
        'prompt' => (string) old('prompt', ''),
        // The instructions the setup was filled in from; null when it was filled in by hand.
        'readPrompt' => old('prompt_read') ? (string) old('prompt') : null,
        'title' => (string) old('title', ''), 'code' => (string) old('code', ''), 'duration' => old('duration_minutes', $paper->duration_minutes),
        'perCandidate' => old('questions_per_candidate') ?? '',
        'sections' => array_values(old('sections', [['title' => 'Section A', 'instructions' => '', 'pick_count' => '', 'rows' => [$row]]])),
        'difficulty' => old('difficulty', ['easy' => 30, 'medium' => 50, 'hard' => 20]),
        'topics' => array_values(old('topics') ?? []),
        'notes' => [], 'statedTotal' => null, 'newRow' => $row, 'isNew' => ! $target, 'max' => PaperBlueprint::MAX_QUESTIONS,
        'objective' => [Question::TYPE_MCQ_SINGLE, Question::TYPE_MCQ_MULTIPLE],
    ];
    $moreOpen = $errors->hasAny(['course_id', 'description', 'instructions', 'questions_per_candidate'])
        || old('questions_per_candidate') || old('description') || old('instructions') || old('course_id');
@endphp
<x-layouts.app title="Generate with AI">
    <x-page-header :title="$target ? 'Generate questions with AI' : 'Generate a paper with AI'"
                   :subtitle="$target ? $target->displayCode().' — '.$target->title : 'Describe the paper, check the setup, then review every question before it is added.'"
                   :back="$target ? route('admin.papers.show', $target) : route('admin.papers.index')" :back-label="$target ? 'Back to paper' : 'Papers'" />

    @if ($workerStopped)
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="alert">The AI service is not running at the moment, so requests will wait. Please tell your administrator. You can already prepare the setup yourself.</div>
    @endif

    <form method="POST" action="{{ route('admin.papers.ai.store') }}" class="grid gap-6 lg:grid-cols-3" x-ref="form"
          x-data="{
              ...@js($state), typed: false, busy: false, reading: false, queued: true, waited: 0, error: '', run: 0,
              stale() { return this.readPrompt !== null && this.prompt.trim() !== this.readPrompt.trim() },
              num(value) { return Number(value) || 0 },
              sum(list) { return list.reduce((a, b) => a + b, 0) },
              isObjective(type) { return this.objective.includes(type) },
              marksOf(section) { return section.rows.flatMap(r => Array(Math.min(Math.max(0, Math.floor(this.num(r.count))), 1000)).fill(this.num(r.marks))) },
              count() { return this.sum(this.sections.map(s => this.marksOf(s).length)) },
              marks() {
                  const all = this.sections.flatMap(s => this.marksOf(s));
                  let total = this.sum(this.sections.map(s => {
                      const marks = this.marksOf(s).sort((a, b) => b - a);
                      return this.sum(this.num(s.pick_count) ? marks.slice(0, this.num(s.pick_count)) : marks);
                  }));
                  if (this.num(this.perCandidate) && all.length) total = Math.min(total, this.sum(all) / all.length * this.num(this.perCandidate));
                  return Math.round(total * 100) / 100;
              },
              percent() { return this.sum(Object.values(this.difficulty).map(p => this.num(p))) },
              topicCount() { return this.sum(this.topics.map(t => this.num(t.count))) },
              problems() {
                  const list = [], count = this.count(), drawn = this.isNew ? this.num(this.perCandidate) : 0;
                  if (count > this.max) list.push(`Generate at most ${this.max} questions at a time. You have ${count}.`);
                  if (this.topicCount() > count) list.push(`Your topics need ${this.topicCount()} questions, but the sections have ${count}. Add questions or lower the topic numbers.`);
                  if (this.percent() !== 100) list.push(`Difficulty adds up to ${this.percent()}%. It must be 100%.`);
                  this.sections.forEach((s, i) => {
                      if (this.num(s.pick_count) > this.marksOf(s).length) list.push(`Section ${i + 1} gives each candidate ${s.pick_count} questions but has only ${this.marksOf(s).length}.`);
                  });
                  if (drawn > count) list.push(`Each candidate gets ${drawn} questions, but the paper has only ${count}.`);
                  if (this.isNew && (drawn || this.sections.some(s => this.num(s.pick_count))) && new Set(this.sections.flatMap(s => this.marksOf(s))).size > 1) {
                      list.push('Candidates get a random selection, so every question must have the same marks.');
                  }
                  return list;
              },
              hints() {
                  const differs = this.isNew && this.statedTotal && this.statedTotal !== this.marks();
                  return [...(differs ? [`Your instructions say ${this.statedTotal} marks, but these questions give ${this.marks()}.`] : []), ...this.notes];
              },
              async read() {
                  const run = ++this.run, prompt = this.prompt, form = this.$refs.form;
                  const stop = message => { if (run === this.run) { this.reading = false; this.error = message } };
                  this.error = ''; this.waited = 0; this.queued = true; this.reading = true;
                  try {
                      const body = new FormData();
                      body.append('_token', form._token.value); body.append('prompt', prompt); body.append('provider', form.provider.value);
                      const start = await fetch(@js(route('admin.papers.ai.plan')), { method: 'POST', body, headers: { Accept: 'application/json' } });
                      const reply = await start.json();
                      if (!start.ok) return stop(start.status === 429 ? 'Too many requests. Wait a minute and try again.' : reply.message || 'The instructions could not be read. Try again.');
                      while (run === this.run) {
                          await new Promise(resolve => setTimeout(resolve, 2000));
                          if (run !== this.run) return;
                          this.waited += 2;
                          const poll = await fetch(reply.url, { headers: { Accept: 'application/json' } });
                          if (!poll.ok) return stop('The instructions could not be read. Try again.');
                          const result = await poll.json();
                          if (run !== this.run) return;
                          this.queued = result.status === 'queued';
                          if (result.status === 'failed') return stop(result.error);
                          if (result.status === 'ready') return this.fill(result.plan, prompt);
                      }
                  } catch (e) { stop('The connection was lost. Try again.') }
              },
              fill(plan, prompt) {
                  if (plan.sections.length) this.sections = plan.sections;
                  if (plan.difficulty) this.difficulty = plan.difficulty;
                  this.topics = plan.topics;
                  if (plan.title) this.title = plan.title;
                  if (plan.code && !this.code) this.code = plan.code;
                  if (plan.duration_minutes) this.duration = plan.duration_minutes;
                  this.notes = plan.notes; this.statedTotal = plan.total_marks; this.readPrompt = prompt; this.reading = false;
                  this.show();
              },
              byHand() { this.run++; this.reading = false; this.error = ''; this.show() },
              show() {
                  this.step = 2;
                  // Alpine shows the step in the next frame; it cannot be scrolled to before that.
                  const ready = () => { this.$refs.setup.scrollIntoView({ behavior: 'instant', block: 'start' }); this.$refs.setup.focus({ preventScroll: true }) };
                  requestAnimationFrame(() => requestAnimationFrame(ready));
              },
          }" @input="typed = true" @submit="busy = true" @beforeunload.window="if (typed && !busy && prompt.trim()) $event.preventDefault()">
        @csrf
        @if ($target)<input type="hidden" name="paper_id" value="{{ $target->id }}">@endif
        <input type="hidden" name="prompt_read" :value="readPrompt !== null ? 1 : 0">

        <div class="space-y-6 lg:col-span-2">
            <div class="card card-body space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="card-title">1. Describe {{ $target ? 'the questions' : 'the paper' }}</h2>
                    <button type="button" class="btn-secondary btn-sm" @click="$dispatch('open-modal', 'prompt-help')"><x-icon name="question" class="size-4" /> Help and template</button>
                </div>
                <x-textarea name="prompt" :label="$target ? 'What questions do you want?' : 'What do you want in this paper?'" rows="10" required maxlength="30000" x-model="prompt"
                            placeholder="e.g. A 45-minute physiology mid-term: 10 MCQs of 1 mark and 2 long questions of 5 marks. 7 questions on the heart, 5 on the kidney. No trick questions."
                            help="Write in your own words: topics, number of questions, marks, time, level, style. Leave out confidential or personal information." />
                <x-select name="provider" label="AI provider and model" :options="$providers" :value="$provider" required />
                <div class="rounded-lg border border-line bg-slate-50 p-4 text-sm text-slate-700" x-show="reading" x-cloak role="status">
                    <p class="flex items-center gap-2 font-medium"><span class="spinner"></span> <span x-text="queued ? 'Waiting to start…' : 'Reading your instructions…'">Waiting to start…</span></p>
                    <p class="mt-1" x-show="!queued && waited >= 10">This can take a minute or more. Your text stays here.</p>
                    <p class="mt-1 text-amber-800" x-show="queued && waited >= 20">The AI service is busy or not running. You can keep waiting<span x-show="step === 1">, or choose "Fill in the setup myself"</span>. If it does not start, tell your administrator.</p>
                </div>
                <p class="field-error" x-show="error" x-cloak x-text="error" role="alert"></p>
                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" :class="step === 1 || stale() ? 'btn-primary' : 'btn-secondary'" :disabled="reading || prompt.trim().length < 10" @click="read()"><x-icon name="sparkles" class="size-4" /> <span x-text="step === 1 ? 'Set up the paper' : 'Update the setup'"></span></button>
                    <button type="button" class="btn-ghost" x-show="step === 1" @click="byHand()">Fill in the setup myself</button>
                    <button type="button" class="btn-ghost" x-show="step === 2 && reading" x-cloak @click="run++; reading = false">Cancel</button>
                </div>
            </div>

            <div class="space-y-6" x-show="step === 2" x-cloak>
                <div x-ref="setup" tabindex="-1" class="scroll-mt-24 outline-none">
                    <h2 class="card-title">2. Check the setup</h2>
                    <p class="mt-1 text-sm text-slate-600">These fields decide the numbers. Change anything you like; your instructions then only guide what the questions are about.</p>
                </div>

                @unless ($target)
                    <div class="card card-body space-y-5">
                        <h3 class="card-title">Paper</h3>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-input name="title" label="Title" required maxlength="255" class="sm:col-span-2" x-model="title" placeholder="e.g. Pharmacology – Mid-term" />
                            <x-input name="code" label="Code" required maxlength="40" x-model="code" placeholder="PHARM-MID" help="Unique. Letters, numbers, . _ -" />
                            <x-input name="duration_minutes" label="Duration (minutes)" type="number" min="1" max="1440" required x-model="duration" />
                        </div>
                        <details class="text-sm" @if ($moreOpen) open @endif>
                            <summary class="cursor-pointer font-medium text-ink">More options</summary>
                            <div class="mt-4 space-y-5">
                                <x-select name="course_id" label="Course" :options="$courses" placeholder="Not linked to a course" />
                                <x-textarea name="description" label="Internal description" rows="2" help="For staff only. Candidates do not see it; the AI does." />
                                <x-rich-editor name="instructions" :value="old('instructions')" label="Instructions for candidates" toolbar="compact" :uploads="false"
                                               help="Shown on the start page of the examination and at the top of the printed paper." />
                                <x-input name="questions_per_candidate" label="Questions per candidate" type="number" min="1" x-model="perCandidate" placeholder="All"
                                         help="Set a number to draw that many questions at random for each candidate. All questions must then have the same marks." />
                                <x-checkbox name="shuffle_questions" label="Shuffle question order" help="Each candidate gets a different order (within sections)." />
                                <x-checkbox name="shuffle_options" label="Shuffle MCQ options" />
                            </div>
                        </details>
                    </div>
                @endunless

                <div class="card card-body space-y-5">
                    <h3 class="card-title">Sections and questions</h3>
                    @foreach (array_unique([...$errors->get('sections'), ...Arr::flatten($errors->get('sections.*'))]) as $message)<p class="field-error">{{ $message }}</p>@endforeach
                    <template x-for="(section, s) in sections" :key="s">
                        <fieldset class="space-y-4 rounded-xl border border-line p-4">
                            <legend class="px-1 text-sm font-semibold text-ink" x-text="'Section ' + (s + 1)"></legend>
                            <div class="grid gap-4 sm:grid-cols-3">
                                <label class="block sm:col-span-2"><span class="label">Title</span><input class="input" type="text" maxlength="255" :name="`sections[${s}][title]`" x-model="section.title"></label>
                                <label class="block"><span class="label">Per candidate</span><input class="input" type="number" min="1" :name="`sections[${s}][pick_count]`" x-model="section.pick_count" placeholder="All" title="Number of questions of this section drawn at random for each candidate"></label>
                                <label class="block sm:col-span-3"><span class="label">Section instructions (optional)</span><input class="input" type="text" maxlength="2000" :name="`sections[${s}][instructions]`" x-model="section.instructions"></label>
                            </div>
                            <template x-for="(row, r) in section.rows" :key="r">
                                <div class="grid grid-cols-2 items-end gap-3 border-t border-line pt-4 sm:grid-cols-4">
                                    <label class="col-span-2 block sm:col-span-4"><span class="label">Question type</span>
                                        <select class="input" :name="`sections[${s}][rows][${r}][type]`" x-model="row.type">
                                            @foreach (Question::TYPES as $type => $label)<option value="{{ $type }}">{{ $label }}</option>@endforeach
                                        </select></label>
                                    <label class="block"><span class="label">Questions</span><input class="input" type="number" min="1" max="{{ PaperBlueprint::MAX_QUESTIONS }}" required :name="`sections[${s}][rows][${r}][count]`" x-model="row.count"></label>
                                    <label class="block"><span class="label">Marks each</span><input class="input" type="number" min="0.25" step="0.25" required :name="`sections[${s}][rows][${r}][marks]`" x-model="row.marks"></label>
                                    <template x-if="isObjective(row.type)"><label class="block"><span class="label">If wrong, −</span><input class="input" type="number" min="0" step="any" :name="`sections[${s}][rows][${r}][negative_marks]`" x-model="row.negative_marks"></label></template>
                                    <template x-if="isObjective(row.type)"><label class="block"><span class="label">Options</span><input class="input" type="number" min="2" max="{{ count(Question::LETTERS) }}" :name="`sections[${s}][rows][${r}][options]`" x-model="row.options"></label></template>
                                    <button type="button" class="btn-ghost btn-sm col-span-2 justify-self-start sm:col-span-4" x-show="section.rows.length > 1" @click="section.rows.splice(r, 1)">Remove this question type</button>
                                </div>
                            </template>
                            <div class="flex flex-wrap gap-2">
                                <button type="button" class="btn-secondary btn-sm" @click="section.rows.push({ ...newRow })"><x-icon name="plus" class="size-4" /> Add question type</button>
                                <button type="button" class="btn-ghost btn-sm" x-show="sections.length > 1" @click="sections.splice(s, 1)"><x-icon name="trash" class="size-4" /> Remove section</button>
                            </div>
                        </fieldset>
                    </template>
                    <button type="button" class="btn-secondary" @click="sections.push({ title: 'Section ' + String.fromCharCode(65 + sections.length), instructions: '', pick_count: '', rows: [{ ...newRow }] })"><x-icon name="layers" class="size-4" /> Add section</button>
                </div>

                <div class="card card-body space-y-4">
                    <h3 class="card-title">Questions per topic (optional)</h3>
                    @foreach (array_unique([...$errors->get('topics'), ...Arr::flatten($errors->get('topics.*'))]) as $message)<p class="field-error">{{ $message }}</p>@endforeach
                    <template x-for="(topic, t) in topics" :key="t">
                        <div class="flex items-end gap-3">
                            <label class="block min-w-0 flex-1"><span class="label">Topic</span><input class="input" type="text" maxlength="200" required :name="`topics[${t}][name]`" x-model="topic.name"></label>
                            <label class="block w-28"><span class="label">Questions</span><input class="input" type="number" min="1" required :name="`topics[${t}][count]`" x-model="topic.count"></label>
                            <button type="button" class="btn-ghost" @click="topics.splice(t, 1)" :aria-label="`Remove topic ${topic.name || t + 1}`"><x-icon name="trash" class="size-4" /></button>
                        </div>
                    </template>
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" class="btn-secondary btn-sm" @click="topics.push({ name: '', count: 1 })"><x-icon name="plus" class="size-4" /> Add topic</button>
                        <p class="text-sm text-slate-600" x-show="topics.length && topicCount() < count()"><span x-text="count() - topicCount()"></span> more question(s) can be on any topic in your instructions.</p>
                    </div>
                </div>

                <div class="card card-body space-y-4">
                    <div class="flex items-center justify-between gap-3"><h3 class="card-title">Difficulty</h3><span class="num text-sm" :class="percent() === 100 ? 'text-slate-600' : 'font-semibold text-red-800'" x-text="'Total ' + percent() + '%'"></span></div>
                    @error('difficulty')<p class="field-error">{{ $message }}</p>@enderror
                    <div class="grid grid-cols-3 gap-4">
                        @foreach (PaperBlueprint::DIFFICULTIES as $key => $label)
                            <label class="block"><span class="label">{{ $label }} %</span><input class="input" type="number" min="0" max="100" required name="difficulty[{{ $key }}]" x-model="difficulty.{{ $key }}"></label>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="space-y-6">
            <div class="lg:sticky lg:top-24" x-show="step === 2" x-cloak>
                <div class="card card-body space-y-4">
                    <h2 class="card-title">{{ $target ? 'To generate' : 'Your paper' }}</h2>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-600">Questions</dt><dd class="num font-semibold text-ink" x-text="count()"></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-600">Total marks</dt><dd class="num font-semibold text-ink" x-text="marks()"></dd></div>
                        @unless ($target)<div class="flex justify-between gap-3"><dt class="text-slate-600">Time</dt><dd class="num font-semibold text-ink"><span x-text="duration || '–'"></span> min</dd></div>@endunless
                    </dl>
                    <div aria-live="polite" class="space-y-3">
                        <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900" x-show="stale()">
                            <p>You changed the instructions after the setup was filled in.</p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <button type="button" class="btn-secondary btn-sm" :disabled="reading" @click="read()">Update the setup</button>
                                <button type="button" class="btn-ghost btn-sm" @click="readPrompt = prompt; notes = []; statedTotal = null">Keep this setup</button>
                            </div>
                        </div>
                        <ul class="list-disc space-y-1 rounded-lg border border-red-200 bg-red-50 py-3 pr-3 pl-7 text-sm text-red-800" x-show="problems().length"><template x-for="text in problems()" :key="text"><li x-text="text"></li></template></ul>
                        <div class="rounded-lg border border-line bg-slate-50 p-3 text-sm text-slate-700" x-show="hints().length">
                            <p class="font-medium">Please check</p>
                            <ul class="mt-1 list-disc space-y-1 pl-4"><template x-for="text in hints()" :key="text"><li x-text="text"></li></template></ul>
                        </div>
                    </div>
                    <button class="btn-primary w-full" :disabled="busy || reading || stale() || problems().length > 0"><span x-show="busy" x-cloak class="spinner"></span><x-icon x-show="!busy" name="sparkles" class="size-4" /> Generate</button>
                </div>
            </div>

            @if ($recent->isNotEmpty())
                <div class="card" x-show="step === 1">
                    <div class="card-header"><h2 class="card-title">Your recent drafts</h2></div>
                    <ul class="divide-y divide-line text-sm">
                        @foreach ($recent as $d)
                            <li class="space-y-1.5 px-6 py-3">
                                <a href="{{ route('admin.papers.ai.show', $d) }}" class="block font-medium break-words text-ink hover:text-brand">{{ $d->parameters['paper']['title'] ?? $d->question_count.' questions' }}</a>
                                <p class="flex flex-wrap items-center gap-2 text-xs text-slate-500"><span class="{{ $d::STATUSES[$d->status][0] }}">{{ $d::STATUSES[$d->status][1] }}</span> @dt($d->created_at)</p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </form>

    <x-modal name="prompt-help" title="How to describe the paper" max-width="2xl">
        <div class="space-y-4 text-sm text-slate-700" x-data="{
            template: @js($template), example: @js($example), shown: 'template',
            insert() {
                const box = document.getElementById('prompt');
                box.value = (box.value.trim() ? box.value.trimEnd() + '\n\n' : '') + this[this.shown];
                box.dispatchEvent(new Event('input', { bubbles: true }));
                this.$dispatch('close-modal', 'prompt-help');
                setTimeout(() => box.focus(), 250);
            } }">
            <p>You can write freely. The template helps you not to forget anything: replace the text in [brackets] and delete the lines you do not need.</p>
            <p>The setup is filled in from what you write. Where you leave something out, you get a suggestion that you can change.</p>
            <div class="flex gap-2" role="group" aria-label="Choose what to show">
                <button type="button" class="btn-sm" :class="shown === 'template' ? 'btn-primary' : 'btn-secondary'" :aria-pressed="shown === 'template'" @click="shown = 'template'">Template</button>
                <button type="button" class="btn-sm" :class="shown === 'example' ? 'btn-primary' : 'btn-secondary'" :aria-pressed="shown === 'example'" @click="shown = 'example'">Filled example</button>
            </div>
            <pre class="max-h-80 overflow-y-auto rounded-lg border border-line bg-slate-50 p-4 font-sans whitespace-pre-wrap" tabindex="0" x-text="$data[shown]"></pre>
            <div class="flex flex-wrap items-center justify-end gap-3">
                <span class="text-xs text-slate-500">Added below anything you have already written.</span>
                <button type="button" class="btn-primary" @click="insert()" x-text="shown === 'template' ? 'Use this template' : 'Use this example'"></button>
            </div>
        </div>
    </x-modal>
</x-layouts.app>
