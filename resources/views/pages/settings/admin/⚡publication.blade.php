<?php

use App\Services\SettingsService;
use Flux\Flux;
use Livewire\Component;

new class extends Component
{
    private const FEATURES = [
        SettingsService::LIKES_PUBLISHED => 'Like alle attività',
        SettingsService::RECOMMENDATIONS_PUBLISHED => 'Segnalazioni rinforzo',
        SettingsService::TEACHER_SCHEDULE_PUBLISHED => 'Orario docenti',
        SettingsService::STUDENT_SCHEDULE_PUBLISHED => 'Orario studenti',
    ];

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function toggle(string $key, SettingsService $settings): void
    {
        abort_unless(array_key_exists($key, self::FEATURES), 422);

        $published = ! $settings->isPublished($key);
        $settings->set($key, $published);

        Flux::toast(text: self::FEATURES[$key].($published ? ': pubblicato.' : ': non pubblicato.'), variant: 'success');
    }

    public function with(): array
    {
        $settings = app(SettingsService::class);
        $features = [];

        foreach (self::FEATURES as $key => $label) {
            $features[$key] = ['label' => $label, 'published' => $settings->isPublished($key)];
        }

        return ['features' => $features];
    }
};
?>

<section class="w-full">
    @include('partials.settings-admin-heading')

    <x-pages::settings.admin.layout heading="Pubblicazione" subheading="Scegli quali funzionalità rendere disponibili a docenti e studenti">
        <div class="space-y-4">
            @foreach ($features as $key => $feature)
                <flux:switch
                    :label="$feature['label']"
                    :description="$feature['published'] ? 'Pubblicato' : 'Non pubblicato'"
                    :checked="$feature['published']"
                    wire:click="toggle('{{ $key }}')"
                    wire:confirm="{{ $feature['published'] ? 'Disattivare la pubblicazione?' : 'Attivare la pubblicazione?' }}"
                    wire:loading.attr="disabled"
                    wire:target="toggle"
                    wire:key="publication-{{ $key }}"
                />
            @endforeach
            <flux:text size="sm">Le pagine orario per docenti e studenti saranno disponibili in futuro.</flux:text>
        </div>
    </x-pages::settings.admin.layout>
</section>