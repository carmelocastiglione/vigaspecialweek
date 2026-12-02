<?php

use App\Models\User;
use App\Models\Department;
use App\Models\SchoolClass;
use App\Livewire\Forms\UserProfileForm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Role;

new class extends Component
{
    #[Title('Crea Nuovo Utente')]
    public string $userType = 'none';
    public string $name = '';
    public string $surname = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public array $roles = [];
    public UserProfileForm $profile;

    public function mount(?string $type = null): void
    {
        abort_unless(in_array($type, [null, 'student', 'teacher'], true), 404);

        $this->userType = $type ?? 'none';
        $this->profile->type = $this->userType;
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'surname' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'roles' => ['array'],
            'roles.*' => ['integer', 'exists:roles,id'],
        ];
    }

    public function save(): void
    {
        $this->authorize('create', User::class);
        
        $this->profile->type = $this->userType;

        $validated = $this->validate();
        $profile = $this->profile->validateProfile();

        $data = [
            'name' => $validated['name'],
            'surname' => $validated['surname'],
            'email' => $validated['email'],
        ];

        if (! empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        DB::transaction(function () use ($data, $validated, $profile): void {
            $user = User::create($data);
            $roles = Role::whereIn('id', $validated['roles'])->whereNotIn('name', ['student', 'teacher'])->pluck('name')->all();
            if ($profile['type'] !== 'none') {
                $roles[] = $profile['type'];
            }
            $user->syncRoles($roles);
            $this->profile->saveFor($user, $profile);
        });

        session()->flash('status', 'Utente creato con successo!');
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
        <flux:heading size="lg">{{ match ($userType) { 'student' => 'Crea Nuovo Studente', 'teacher' => 'Crea Nuovo Docente', default => 'Crea Nuovo Utente Generico' } }}</flux:heading>
        <p class="text-gray-600 mt-2">Compila il modulo per aggiungere un nuovo utente</p>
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

            <!-- Password -->
            <flux:field>
                <flux:label>Password</flux:label>
                <flux:input 
                    wire:model="password"
                    type="password"
                    placeholder="Minimo 8 caratteri"
                />
                <flux:error name="password" />
            </flux:field>

            <!-- Conferma Password -->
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

            @if ($userType !== 'none')
                @include('pages.users.profile-fields', ['hasProfile' => false, 'showTypeSelect' => false])
            @endif

            <!-- Ruoli -->
            @include('pages.users.roles-field', ['fixedRoles' => $userType === 'none' ? [] : [$userType]])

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
                    Crea Utente
                </flux:button>
            </div>
        </form>
    </flux:card>
</div>