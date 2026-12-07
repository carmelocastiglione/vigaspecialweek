<x-layouts::app :title="__('Dashboard')">
    <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 pb-8 sm:gap-8">
        {{-- Il benvenuto identifica la dashboard senza duplicare la navigazione della sidebar. --}}
        <header class="relative isolate overflow-hidden rounded-3xl bg-gradient-to-br from-violet-950 via-violet-800 to-fuchsia-800 px-6 py-8 text-white shadow-lg shadow-violet-950/10 sm:px-10 sm:py-10">
            <div aria-hidden="true" class="pointer-events-none absolute -right-10 -top-20 size-64 rounded-full border border-white/10 bg-white/5"></div>
            <div aria-hidden="true" class="pointer-events-none absolute bottom-0 right-24 size-28 translate-y-1/2 rounded-full bg-fuchsia-400/20 blur-2xl"></div>
            <div class="relative flex items-start gap-4">
                <span class="hidden rounded-2xl bg-white/15 p-3 ring-1 ring-white/20 sm:block">
                    <flux:icon.sparkles aria-hidden="true" class="size-6 text-violet-100" />
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-violet-200">Viga Special Week</p>
                    <h1 class="mt-2 text-2xl font-semibold tracking-tight text-white sm:text-3xl">Bentornato, {{ auth()->user()->name }}</h1>
                    <p class="mt-2 max-w-xl text-sm leading-6 text-violet-100 sm:text-base">Una panoramica delle informazioni più importanti per te.</p>
                </div>
            </div>
        </header>

        {{-- Le scadenze sono informative: non abilitano né disabilitano automaticamente le funzioni. --}}
        <section aria-labelledby="dashboard-deadlines" class="rounded-3xl border border-violet-100 bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900 sm:p-6">
            <div class="flex items-center gap-3">
                <span class="rounded-xl bg-violet-100 p-2.5 text-violet-700 dark:bg-violet-900/50 dark:text-violet-300">
                    <flux:icon.calendar-days aria-hidden="true" class="size-5" />
                </span>
                <div>
                    <h2 id="dashboard-deadlines" class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-white">Prossime scadenze</h2>
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">Le date da tenere a mente</p>
                </div>
            </div>
            <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @forelse ($deadlines as $deadline)
                    @php($daysRemaining = (int) today()->diffInDays($deadline->date, false))
                    <div class="flex min-w-0 items-center gap-3 rounded-2xl border border-zinc-100 bg-zinc-50/80 p-4 dark:border-zinc-700 dark:bg-zinc-800/60">
                        <div class="flex size-12 shrink-0 flex-col items-center justify-center rounded-xl bg-white text-violet-700 shadow-sm dark:bg-zinc-900 dark:text-violet-300">
                            <span class="text-lg font-bold leading-none">{{ $deadline->date->format('d') }}</span>
                            <span class="mt-1 text-[10px] font-semibold leading-none">{{ $deadline->date->format('m/Y') }}</span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="break-words text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $deadline->title }}</p>
                            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $deadline->date->format('d/m/Y') }}</p>
                        </div>
                        <flux:badge size="sm" :color="$daysRemaining <= 7 ? 'amber' : 'violet'">
                            {{ $daysRemaining === 0 ? 'Oggi' : ($daysRemaining === 1 ? 'Tra 1 giorno' : 'Tra '.$daysRemaining.' giorni') }}
                        </flux:badge>
                    </div>
                @empty
                    <div class="rounded-2xl border border-dashed border-zinc-200 px-4 py-5 dark:border-zinc-700 sm:col-span-2 xl:col-span-3">
                        <flux:text>Nessuna scadenza imminente.</flux:text>
                        @role('admin')
                            <flux:text class="mt-1">Puoi aggiungere le scadenze nelle impostazioni amministrative.</flux:text>
                        @endrole
                    </div>
                @endforelse
            </div>
        </section>

        @role('admin')
            {{-- I controlli segnalano solo problemi misurabili nei dati attuali. --}}
            <section aria-labelledby="dashboard-attention">
                <div class="flex items-center gap-3">
                    <span class="rounded-xl bg-amber-100 p-2.5 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">
                        <flux:icon.clipboard-document-check aria-hidden="true" class="size-5" />
                    </span>
                    <div>
                        <h2 id="dashboard-attention" class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-white">Dati da completare</h2>
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Un colpo d'occhio sulla preparazione</p>
                    </div>
                </div>
                <div class="mt-4 grid gap-4 lg:grid-cols-3">
                    <flux:card class="h-full rounded-3xl border-violet-100 dark:border-zinc-700 lg:col-span-1">
                        <p class="text-xs font-semibold uppercase tracking-wider text-violet-700 dark:text-violet-300">Archivi</p>
                        <flux:heading level="3" class="mt-2">Archivi ancora vuoti</flux:heading>
                        @if ($missingTables->isEmpty())
                            <flux:text class="mt-3">Tutti gli archivi principali contengono dati.</flux:text>
                        @else
                            <div class="mt-4 flex flex-wrap gap-2">
                                @foreach ($missingTables as $table)
                                    <flux:badge color="amber">{{ $table }}</flux:badge>
                                @endforeach
                            </div>
                        @endif
                        <flux:text class="mt-4">Un archivio popolato non garantisce che i dati siano completi.</flux:text>
                    </flux:card>
                    <flux:card class="h-full rounded-3xl border-violet-100 dark:border-zinc-700 lg:col-span-2">
                        <p class="text-xs font-semibold uppercase tracking-wider text-violet-700 dark:text-violet-300">Controlli</p>
                        <flux:heading level="3" class="mt-2">Elementi da verificare</flux:heading>
                        <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                            <li class="flex items-center justify-between gap-3 rounded-xl bg-zinc-50 p-3 text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"><span>Docenti senza profilo:</span> <strong class="text-lg text-zinc-900 dark:text-white">{{ $teachersWithoutProfiles }}</strong></li>
                            <li class="flex items-center justify-between gap-3 rounded-xl bg-zinc-50 p-3 text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"><span>Studenti senza profilo:</span> <strong class="text-lg text-zinc-900 dark:text-white">{{ $studentsWithoutProfiles }}</strong></li>
                            <li class="flex items-center justify-between gap-3 rounded-xl bg-zinc-50 p-3 text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"><span>Studenti senza classe:</span> <strong class="text-lg text-zinc-900 dark:text-white">{{ $studentsWithoutClass }}</strong></li>
                            @if ($teachersWithoutAssignments !== null)
                                <li class="flex items-center justify-between gap-3 rounded-xl bg-zinc-50 p-3 text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"><span>Docenti senza assegnazioni:</span> <strong class="text-lg text-zinc-900 dark:text-white">{{ $teachersWithoutAssignments }}</strong></li>
                            @endif
                            <li class="flex items-center justify-between gap-3 rounded-xl bg-zinc-50 p-3 text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"><span>Classi senza studenti:</span> <strong class="text-lg text-zinc-900 dark:text-white">{{ $classesWithoutStudents }}</strong></li>
                            <li class="flex items-center justify-between gap-3 rounded-xl bg-zinc-50 p-3 text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"><span>Classi senza coordinatore:</span> <strong class="text-lg text-zinc-900 dark:text-white">{{ $classesWithoutCoordinator }}</strong></li>
                            <li class="flex items-center justify-between gap-3 rounded-xl bg-zinc-50 p-3 text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"><span>Dipartimenti senza coordinatore:</span> <strong class="text-lg text-zinc-900 dark:text-white">{{ $departmentsWithoutCoordinator }}</strong></li>
                        </ul>
                    </flux:card>
                </div>
            </section>

            {{-- Il riepilogo dei like aggrega l'interesse, senza esporre le preferenze individuali. --}}
            <section aria-labelledby="dashboard-likes">
                <div class="flex items-center gap-3">
                    <span class="rounded-xl bg-rose-100 p-2.5 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">
                        <flux:icon.heart aria-hidden="true" class="size-5" />
                    </span>
                    <div>
                        <h2 id="dashboard-likes" class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-white">Interesse per le attività</h2>
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Like ricevuti e attività senza like</p>
                    </div>
                </div>
                <div class="mt-4 grid gap-4 lg:grid-cols-3">
                    <flux:card class="rounded-3xl border-violet-100 dark:border-zinc-700 lg:col-span-2">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="rounded-2xl bg-violet-50 p-4 dark:bg-violet-950/40">
                                <p class="text-sm font-medium text-violet-700 dark:text-violet-300">Like complessivi</p>
                                <p class="mt-2 text-3xl font-semibold tracking-tight text-violet-950 dark:text-violet-100">{{ $likesCount }}</p>
                            </div>
                            <div class="rounded-2xl bg-rose-50 p-4 dark:bg-rose-950/30">
                                <p class="text-sm font-medium text-rose-700 dark:text-rose-300">Attività senza like</p>
                                <p class="mt-2 text-3xl font-semibold tracking-tight text-rose-950 dark:text-rose-100">{{ $activitiesWithoutLikes }}</p>
                            </div>
                        </div>
                        <div class="mt-4 rounded-2xl border border-zinc-100 p-4 dark:border-zinc-700">
                            <p class="text-sm font-medium text-zinc-800 dark:text-zinc-200">Like attivi ricevuti negli ultimi 7 giorni (incluso oggi): <strong>{{ $likesLastSevenDays }}</strong></p>
                            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Nei 7 giorni precedenti: <strong>{{ $likesPreviousSevenDays }}</strong></p>
                        </div>
                    </flux:card>
                    <flux:card class="rounded-3xl border-violet-100 dark:border-zinc-700">
                        <p class="text-xs font-semibold uppercase tracking-wider text-violet-700 dark:text-violet-300">In evidenza</p>
                        <flux:heading level="3" class="mt-2">Attività più apprezzate</flux:heading>
                        <ul class="mt-4 space-y-3 text-sm text-zinc-700 dark:text-zinc-300">
                            @forelse ($topActivities as $activity)
                                <li class="flex items-start justify-between gap-3">
                                    <span class="min-w-0 break-words">{{ $activity->title }}</span>
                                    <strong class="shrink-0 rounded-full bg-rose-50 px-2.5 py-1 text-xs text-rose-700 dark:bg-rose-950/40 dark:text-rose-300">{{ $activity->liked_by_users_count }} like</strong>
                                </li>
                            @empty
                                <li>Nessun like registrato.</li>
                            @endforelse
                        </ul>
                    </flux:card>
                </div>
            </section>

            <section aria-labelledby="dashboard-recommendations">
                <div class="flex items-center gap-3">
                    <span class="rounded-xl bg-amber-100 p-2.5 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">
                        <flux:icon.clipboard-document-check aria-hidden="true" class="size-5" />
                    </span>
                    <div>
                        <h2 id="dashboard-recommendations" class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-white">Segnalazioni di rinforzo</h2>
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Segnalazioni totali e studenti assegnati ai corsi</p>
                    </div>
                </div>
                <flux:card class="mt-4 rounded-3xl border-violet-100 dark:border-zinc-700">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-2xl bg-violet-50 p-4 dark:bg-violet-950/40">
                            <p class="text-sm font-medium text-violet-700 dark:text-violet-300">Segnalazioni totali</p>
                            <p class="mt-2 text-3xl font-semibold tracking-tight text-violet-950 dark:text-violet-100">{{ $recommendationsCount }}</p>
                        </div>
                        <div class="rounded-2xl bg-amber-50 p-4 dark:bg-amber-950/30">
                            <p class="text-sm font-medium text-amber-700 dark:text-amber-300">Studenti segnalati assegnati a un corso</p>
                            <p class="mt-2 text-3xl font-semibold tracking-tight text-amber-950 dark:text-amber-100">{{ $assignedRecommendationsCount }}</p>
                        </div>
                    </div>
                    <flux:text class="mt-4">Conteggio per segnalazione, non per studente distinto.</flux:text>
                </flux:card>
            </section>

            <section aria-labelledby="dashboard-user-activity">
                <div class="flex items-center gap-3">
                    <span class="rounded-xl bg-sky-100 p-2.5 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300">
                        <flux:icon.user-group aria-hidden="true" class="size-5" />
                    </span>
                    <div>
                        <h2 id="dashboard-user-activity" class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-white">Attività degli utenti</h2>
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Login recenti e account senza accessi registrati</p>
                    </div>
                </div>
                <flux:card class="mt-4 rounded-3xl border-violet-100 dark:border-zinc-700">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                            <thead>
                                <tr class="text-left text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                                    <th scope="col" class="px-4 py-3">Ruolo</th>
                                    <th scope="col" class="px-4 py-3 text-right">Ultimi 5 minuti</th>
                                    <th scope="col" class="px-4 py-3 text-right">Oggi</th>
                                    <th scope="col" class="px-4 py-3 text-right">Ultimi 7 giorni</th>
                                    <th scope="col" class="px-4 py-3 text-right">Mai effettuato l'accesso</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                @forelse ($userActivityByRole as $roleActivity)
                                    <tr class="text-zinc-700 dark:text-zinc-300">
                                        <th scope="row" class="whitespace-nowrap px-4 py-3 text-left font-medium text-zinc-900 dark:text-white">
                                            {{ ['admin' => 'Amministratori', 'teacher' => 'Docenti', 'student' => 'Studenti'][$roleActivity->name] ?? ucfirst($roleActivity->name) }}
                                        </th>
                                        <td class="px-4 py-3 text-right tabular-nums">{{ $roleActivity->active_last_five_minutes_count }}</td>
                                        <td class="px-4 py-3 text-right tabular-nums">{{ $roleActivity->active_today_count }}</td>
                                        <td class="px-4 py-3 text-right tabular-nums">{{ $roleActivity->active_last_seven_days_count }}</td>
                                        <td class="px-4 py-3 text-right tabular-nums">{{ $roleActivity->never_logged_in_count }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-4 py-4 text-zinc-500 dark:text-zinc-400">Nessun ruolo configurato.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p class="mt-4 text-xs text-zinc-500 dark:text-zinc-400">I conteggi indicano account con un login nel periodo, non sessioni ancora aperte. Gli account preesistenti senza uno storico registrato sono inclusi tra quelli senza accessi.</p>
                </flux:card>
            </section>
        @else
            <div class="grid gap-6 lg:grid-cols-2">
                @role('teacher')
                    @if ($recommendationsPublished)
                    {{-- Le classi e le segnalazioni riguardano soltanto il docente autenticato. --}}
                    <section aria-labelledby="dashboard-classes" class="min-w-0">
                        <flux:card class="h-full rounded-3xl border-violet-100 dark:border-zinc-700">
                            <div class="flex items-center gap-3">
                                <span class="rounded-xl bg-violet-100 p-2.5 text-violet-700 dark:bg-violet-900/50 dark:text-violet-300"><flux:icon.user-group aria-hidden="true" class="size-5" /></span>
                                <div><h2 id="dashboard-classes" class="text-lg font-semibold text-zinc-900 dark:text-white">Riepilogo recuperi</h2><p class="text-sm text-zinc-500 dark:text-zinc-400">Il tuo riepilogo didattico</p></div>
                            </div>
                            <flux:text class="mt-4">{{ $assignmentCount }} assegnazioni totali. @if ($assignmentCount > 5) Prime 5 assegnazioni: @endif</flux:text>
                            <ul class="mt-4 space-y-2 text-sm text-zinc-700 dark:text-zinc-300">
                                @forelse ($assignments as $assignment)
                                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-zinc-50 p-3 dark:bg-zinc-800">
                                        <span>{{ $assignment->schoolClass->description }} · {{ $assignment->subject->description }}</span>
                                        <strong class="text-violet-700 dark:text-violet-300">{{ $assignment->recommended_students_count }} recuperi</strong>
                                    </li>
                                @empty
                                    <li>Nessuna classe assegnata.</li>
                                @endforelse
                            </ul>
                        </flux:card>
                    </section>
                    @endif

                    @if ($likesPublished)
                    {{-- Mostra i like sulle attività proposte dal docente, senza includere altri autori. --}}
                    <section aria-labelledby="dashboard-teacher-activities" class="min-w-0">
                        <flux:card class="h-full rounded-3xl border-violet-100 dark:border-zinc-700">
                            <div class="flex items-center gap-3">
                                <span class="rounded-xl bg-rose-100 p-2.5 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300"><flux:icon.heart aria-hidden="true" class="size-5" /></span>
                                <div><h2 id="dashboard-teacher-activities" class="text-lg font-semibold text-zinc-900 dark:text-white">Le mie attività</h2><p class="text-sm text-zinc-500 dark:text-zinc-400">L'interesse per le tue proposte</p></div>
                            </div>
                            <flux:text class="mt-4">{{ $teacherActivityCount }} attività proposte. @if ($teacherActivityCount > 5) Prime 5 per like: @endif</flux:text>
                            <ul class="mt-4 space-y-2 text-sm text-zinc-700 dark:text-zinc-300">
                                @forelse ($teacherActivities as $activity)
                                    <li class="flex items-start justify-between gap-3 rounded-xl bg-zinc-50 p-3 dark:bg-zinc-800"><span class="min-w-0 break-words">{{ $activity->title }}</span><strong class="shrink-0 text-rose-700 dark:text-rose-300">{{ $activity->liked_by_users_count }} like</strong></li>
                                @empty
                                    <li>Nessuna attività proposta.</li>
                                @endforelse
                            </ul>
                        </flux:card>
                    </section>
                    @endif
                @endrole

                @role('student')
                    @if ($likesPublished)
                    {{-- Le preferenze sono personali e non includono i like degli altri studenti. --}}
                    <section aria-labelledby="dashboard-favorites" class="min-w-0">
                        <flux:card class="h-full rounded-3xl border-violet-100 dark:border-zinc-700">
                            <div class="flex items-center gap-3">
                                <span class="rounded-xl bg-rose-100 p-2.5 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300"><flux:icon.heart aria-hidden="true" class="size-5" /></span>
                                <div><h2 id="dashboard-favorites" class="text-lg font-semibold text-zinc-900 dark:text-white">Le mie attività preferite</h2><p class="text-sm text-zinc-500 dark:text-zinc-400">Le attività che ti interessano</p></div>
                            </div>
                            <flux:text class="mt-4">{{ $favoriteCount }} attività con il tuo like. @if ($favoriteCount > 5) Prime 5 in ordine alfabetico: @endif</flux:text>
                            <ul class="mt-4 space-y-2 text-sm text-zinc-700 dark:text-zinc-300">
                                @forelse ($favoriteActivities as $activity)
                                    <li class="break-words rounded-xl bg-zinc-50 dark:bg-zinc-800">
                                        @can('viewStudentActivity', $activity)
                                            <a href="{{ route('student.activities.show', $activity) }}" wire:navigate class="block rounded-xl p-3 hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-600 dark:hover:bg-violet-950/40">{{ $activity->title }}</a>
                                        @else
                                            <span class="block p-3">{{ $activity->title }} <span class="text-zinc-500 dark:text-zinc-400">(Dettagli non disponibili)</span></span>
                                        @endcan
                                    </li>
                                @empty
                                    <li>Non hai ancora messo like a nessuna attività.</li>
                                @endforelse
                            </ul>
                        </flux:card>
                    </section>
                    @endif
                @endrole
            </div>
        @endrole
    </div>
</x-layouts::app>
