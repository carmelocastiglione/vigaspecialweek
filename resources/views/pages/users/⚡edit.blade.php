<?php

use App\Models\User;
use App\Models\Department;
use App\Models\SchoolClass;
use App\Livewire\Forms\UserProfileForm;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Role;

new class extends Component
{
    private const PROFILE_ROLES = ['student', 'teacher'];

    #[Title('Modifica Utente')]
    public User $user;
    public string $name = '';
    public string $surname = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public array $roles = [];
    public UserProfileForm $profile;

    #[Locked]
    public string $initialProfileType = 'none';

    public function mount(User $user): void
    {
        $this->user = $user;
        $this->name = $user->name;
        $this->surname = $user->surname;
        $this->email = $user->email;
        $this->roles = $user->roles()->whereNotIn('name', self::PROFILE_ROLES)->pluck('id')->all();
        $this->profile->setUser($user);
        $this->initialProfileType = $this->profile->type;
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'surname' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email,' . $this->user->id],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'roles' => ['array'],
            'roles.*' => ['integer', 'exists:roles,id'],
        ];
    }

    public function save(): void
    {
        $this->authorize('update', $this->user);
        
        $this->profile->type = $this->initialProfileType;

        $validated = $this->validate();
        $profile = $this->profile->validateProfile($this->user);

        DB::transaction(function () use ($validated, $profile): void {
            $user = User::whereKey($this->user->getKey())->lockForUpdate()->firstOrFail();
            $data = [
                'name' => $validated['name'],
                'surname' => $validated['surname'],
                'email' => $validated['email'],
            ];
            if (! empty($validated['password'])) {
                $data['password'] = Hash::make($validated['password']);
            }
            $user->update($data);
            $roles = Role::whereIn('id', $validated['roles'])->whereNotIn('name', self::PROFILE_ROLES)->pluck('name')->all();
            $roles = array_merge($roles, $user->getRoleNames()->intersect(self::PROFILE_ROLES)->all());
            $user->syncRoles($roles);
            $this->profile->saveFor($user, $profile);
        });

        session()->flash('status', 'Utente aggiornato con successo!');
        $this->redirect(route('users.index'));
    }

    public function with(): array
    {
        return [
            'roles' => Role::orderBy('name')->get(),
            'departments' => Department::orderBy('description')->get(),
            'schoolClasses' => SchoolClass::orderBy('description')->get(),
        ];
    }
};

?>

<div>
    <!-- Header -->
    <div class="mb-6">
        <flux:heading size="lg">Modifica Utente</flux:heading>
        <p class="text-gray-600 mt-2">{{ $user->email }} · {{ ['student' => 'Studente', 'teacher' => 'Docente'][$initialProfileType] ?? 'Utente generico' }}</p>
    </div>

    <!-- Form -->
    <flux:card class="max-w-4xl">
        <form wire:submit="save" class="space-y-6">
            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <!-- Nome -->
                <flux:field>
                    <flux:label>Nome <span class="text-red-500 ml-1">*</span></flux:label>
                    <flux:input
                        wire:model="name"
                        type="text"
                        placeholder="es. Giovanni"
                    />
                    <flux:error name="name" />
                </flux:field>

                <!-- Cognome -->
                <flux:field>
                    <flux:label>Cognome <span class="text-red-500 ml-1">*</span></flux:label>
                    <flux:input
                        wire:model="surname"
                        type="text"
                        placeholder="es. Rossi"
                    />
                    <flux:error name="surname" />
                </flux:field>

                <!-- Email -->
                <flux:field class="md:col-span-2">
                    <flux:label>Email <span class="text-red-500 ml-1">*</span></flux:label>
                    <flux:input
                        wire:model="email"
                        type="email"
                        placeholder="es. giovanni@example.com"
                    />
                    <flux:error name="email" />
                </flux:field>

                <!-- Password (opzionale) -->
                <flux:field>
                    <flux:label>Nuova Password</flux:label>
                    <flux:input
                        wire:model="password"
                        type="password"
                        placeholder="Lascia vuoto per non cambiarla"
                    />
                    <flux:error name="password" />
                </flux:field>

                <flux:field>
                    <flux:label>Conferma Password</flux:label>
                    <flux:input
                        wire:model="password_confirmation"
                        type="password"
                        placeholder="Ripeti la password"
                    />
                    <flux:error name="password_confirmation" />
                </flux:field>
            </div>
            @if ($initialProfileType !== 'none')
                @include('pages.users.profile-fields', ['hasProfile' => true, 'showTypeSelect' => false])
            @endif

            <!-- Ruoli -->
            @include('pages.users.roles-field', ['fixedRoles' => $user->getRoleNames()->all()])

            <!-- Pulsanti -->
            <div class="flex gap-3 justify-end pt-4 border-t">
                <flux:button 
                    href="{{ route('users.index') }}"
                    variant="ghost"
                >
                    Annulla
                </flux:button>
                <flux:button 
                    type="submit"
                    variant="primary"
                >
                    Salva Modifiche
                </flux:button>
            </div>
        </form>
    </flux:card>
</div>