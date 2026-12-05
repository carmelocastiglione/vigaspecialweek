    <flux:card>
        <form wire:submit="save" class="space-y-6">
            <flux:field>
                <flux:label>Titolo <span class="text-red-500 ml-1">*</span></flux:label>
                <flux:input wire:model="title" type="text" />
                <flux:error name="title" />
            </flux:field>
            <flux:field>
                <flux:label>Descrizione</flux:label>
                <flux:textarea wire:model="description" />
                <flux:error name="description" />
            </flux:field>
            <div>
                <livewire:user-search-select wire:model="user_id" label="Docente" :teachers-only="true" />
                <flux:error name="user_id" />
            </div>
            <div>
                <livewire:user-search-select wire:model="secondary_user_id" label="Secondo docente" :teachers-only="true" />
                <flux:error name="secondary_user_id" />
            </div>
            <flux:field>
                <flux:label>ID Interno</flux:label>
                <flux:input wire:model="internal_id" type="text" maxlength="255" />
                <flux:error name="internal_id" />
            </flux:field>
            @if ($activityType === \App\Enums\ActivityType::REMEDIAL)
                <flux:field>
                    <flux:label>Materia</flux:label>
                    <flux:select wire:model="subject_id">
                        <option value="">Nessuna materia</option>
                        @foreach ($subjects as $subject)
                            <option value="{{ $subject->id }}" wire:key="subject-{{ $subject->id }}">{{ $subject->description }}</option>
                        @endforeach
                    </flux:select>
                    <flux:error name="subject_id" />
                </flux:field>
                <flux:field>
                    <flux:label>Anno</flux:label>
                    <flux:input wire:model="year" type="number" min="0" max="255" />
                    <flux:error name="year" />
                </flux:field>
            @else
                <flux:field>
                    <flux:label>Categoria</flux:label>
                    <flux:select wire:model="category_id">
                        <option value="">Nessuna categoria</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" wire:key="category-{{ $category->id }}">{{ $category->description }}</option>
                        @endforeach
                    </flux:select>
                    <flux:error name="category_id" />
                </flux:field>
                <flux:field>
                    <flux:label>Attività esterna</flux:label>
                    <flux:select wire:model="external">
                        <option value="">Non specificato</option>
                        <option value="1">Sì</option>
                        <option value="0">No</option>
                    </flux:select>
                    <flux:error name="external" />
                </flux:field>
            @endif
            <flux:field>
                <flux:label>Tipo di aula <span class="text-red-500 ml-1">*</span></flux:label>
                <flux:select wire:model="classroom_type">
                    @foreach (\App\Enums\ClassroomType::cases() as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </flux:select>
                <flux:error name="classroom_type" />
            </flux:field>
            <flux:field>
                <flux:label>Numero massimo di studenti <span class="text-red-500 ml-1">*</span></flux:label>
                <flux:input wire:model="max_students" type="number" min="0" />
                <flux:error name="max_students" />
            </flux:field>
            <flux:field>
                <flux:label>Durata (ore) <span class="text-red-500 ml-1">*</span></flux:label>
                <flux:input wire:model="duration" type="number" min="0" max="255" />
                <flux:error name="duration" />
            </flux:field>
            <flux:field>
                <flux:label>Ripetizioni (dato dell'attività)</flux:label>
                <flux:input wire:model="repetitions" type="number" min="0" max="255" />
                <flux:description>Questo valore non crea né modifica le singole ripetizioni.</flux:description>
                <flux:error name="repetitions" />
            </flux:field>
            <flux:field>
                <flux:label>Indirizzo</flux:label>
                <flux:select wire:model="track">
                    <option value="">Non specificato</option>
                    @foreach (\App\Enums\Track::cases() as $trackOption)
                        <option value="{{ $trackOption->value }}">{{ $trackOption->label() }}</option>
                    @endforeach
                </flux:select>
                <flux:error name="track" />
            </flux:field>
            <flux:field>
                <flux:label>Destinatari</flux:label>
                <flux:select wire:model="track_group">
                    <option value="">Non specificati</option>
                    @foreach (\App\Enums\TrackGroup::cases() as $group)
                        <option value="{{ $group->value }}">{{ $group->label() }}</option>
                    @endforeach
                </flux:select>
                <flux:error name="track_group" />
            </flux:field>
            <flux:field>
                <flux:label>Note</flux:label>
                <flux:textarea wire:model="note" />
                <flux:error name="note" />
            </flux:field>
            <div class="flex gap-3 justify-end pt-4 border-t">
                <flux:button href="{{ route($routePrefix.'.index') }}" variant="ghost">Annulla</flux:button>
                <flux:button type="submit" variant="primary">{{ $submitLabel }}</flux:button>
            </div>
        </form>
    </flux:card>