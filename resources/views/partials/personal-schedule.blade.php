@if ($slotsByNumber->isEmpty())
    <flux:text>Nessuno slot disponibile.</flux:text>
@else
    @if ($assignmentsBySlot->isEmpty())
        <flux:text>Nessuna attività assegnata nel tuo orario.</flux:text>
    @endif
    <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <table class="w-full min-w-[960px] table-fixed border-collapse text-left text-sm">
            <thead class="bg-zinc-50 dark:bg-zinc-800">
                <tr>
                    <th scope="col" class="w-24 border-b border-zinc-200 px-4 py-4 dark:border-zinc-700"><span class="sr-only">Slot</span></th>
                    @foreach ($days as $day => $dayName)
                        <th scope="col" class="border-b border-l border-zinc-200 px-4 py-4 text-center font-semibold text-zinc-900 dark:border-zinc-700 dark:text-zinc-100">{{ $dayName }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($slotsByNumber as $number => $daySlots)
                    <tr wire:key="row-{{ $number }}">
                        <th scope="row" class="bg-zinc-50/70 px-4 py-4 text-center align-top dark:bg-zinc-800/50">
                            <span class="inline-flex rounded-lg bg-white px-2.5 py-1 text-xs font-semibold text-zinc-700 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-200 dark:ring-zinc-700">Slot {{ $number }}</span>
                        </th>
                        @foreach ($days as $day => $dayName)
                            @php($slot = $daySlots->firstWhere('day_of_week', $day))
                            <td wire:key="cell-{{ $number }}-{{ $day }}" @class(['border-l border-zinc-200 p-3 align-top dark:border-zinc-700', 'text-center' => $isStudentSchedule])>
                                @if ($slot)
                                    <div class="flex flex-col items-center gap-3">
                                        <span class="inline-flex rounded-md bg-zinc-100 px-2 py-1 text-xs font-medium text-zinc-600 tabular-nums dark:bg-zinc-800 dark:text-zinc-300">{{ $slot->timeRange() }}</span>
                                        @foreach ($assignmentsBySlot->get($slot->id, collect()) as $assignment)
                                            @php($primaryTeacher = $assignment->effectiveTeacher())
                                            @php($secondaryTeacher = $assignment->effectiveSecondaryTeacher())
                                            <div wire:key="assignment-{{ $assignment->id }}" @class(['flex w-full flex-col gap-1 rounded-lg border border-violet-200 bg-violet-50/70 p-3 text-xs leading-relaxed text-zinc-600 shadow-sm dark:border-violet-800 dark:bg-violet-950/30 dark:text-zinc-300', 'text-center' => $isStudentSchedule, 'text-left' => ! $isStudentSchedule])>
                                                <span class="text-sm font-semibold text-violet-950 dark:text-violet-100">{{ $assignment->activityRepetition->activity->title }}</span>
                                                <span class="font-medium text-violet-700 dark:text-violet-300">{{ $assignment->activityRepetition->name ?: ($assignment->activityRepetition->repetition !== null ? 'Ripetizione '.$assignment->activityRepetition->repetition : 'Ripetizione senza nome') }}</span>
                                                @if ($primaryTeacher || $secondaryTeacher)
                                                    <span>{{ $primaryTeacher ? $primaryTeacher->surname.' '.$primaryTeacher->name : '' }}{{ $primaryTeacher && $secondaryTeacher ? ' · ' : '' }}{{ $secondaryTeacher ? $secondaryTeacher->surname.' '.$secondaryTeacher->name : '' }}</span>
                                                @endif
                                                <span>{{ $assignment->classroom?->description ?? 'Aula non assegnata' }}{{ filled($assignment->classroom?->internal_id) ? ' ('.$assignment->classroom->internal_id.')' : '' }}</span>
                                            </div>
                                        @endforeach
                                        @if ($isStudentSchedule && in_array($slot->id, $requestedSlots))
                                            <div class="flex w-full flex-col gap-1 rounded-lg border border-sky-200 bg-sky-50 p-3 text-center text-xs leading-relaxed shadow-sm dark:border-sky-800 dark:bg-sky-950/30">
                                                <span class="text-sm font-semibold">In attesa di assegnazione</span>
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-zinc-400 dark:text-zinc-600">—</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
