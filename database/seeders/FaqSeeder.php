<?php

namespace Database\Seeders;

use App\Models\Faq;
use Illuminate\Database\Seeder;

class FaqSeeder extends Seeder
{
    public function run(): void
    {
        $faqs = [
            [
                "Che cos'è la Viga Special Week?",
                'È una settimana speciale, dal 19 al 24 gennaio 2026 dedicata al recupero dei debiti e al potenziamento per chi non ha debiti.',
            ],
            [
                'Se ho dei debiti, posso fare anche i corsi di potenziamento?',
                'Si, quando non avrai i corsi di recupero potrai frequentare i corsi di potenziamento.',
            ],
            [
                'Quali sono gli orari della Viga Special Week?',
                'Dal Lunedì al Giovedì 8-14, Venerdì e Sabato dalle 8-12. Ma alcuni possono uscire prima',
            ],
            [
                'Se non ho debiti a che ora esco?',
                'Sempre alle 12',
            ],
            [
                'Se ho un solo debito a che ora esco?',
                'Se hai un solo debito: quando non sei impegnato in attività di recupero, puoi uscire alle 12.',
            ],
            [
                'Quale sarà il mio orario durante la settimana?',
                "Riceverai un orario personale diverso da quello normale, che ti sarà comunicato prima dell'inizio della settimana sull'app VSW",
            ],
            [
                'Devo venire a scuola anche se non ho debiti?',
                'Sì. Anche se non hai debiti, parteciperai ai corsi di potenziamento: sono ore di scuola a tutti gli effetti e la presenza è obbligatoria.',
            ],
            [
                'Cosa faccio se ho uno o più debiti?',
                "Se la tua materia prevede un corso di recupero parteciperai al corso di recupero della materia. Si ricorda che i corsi di recupero sono obbligatori. Se non sei impegnato in recupero, potrai fare attività di potenziamento. Nell'ultimo modulo (dalle 12 alle 14) se non hai i recuperi sarai nei gruppi di studio assistito",
            ],
            [
                'Scegliendo un corso significa che sono automaticamente iscritto?',
                'No, stai esprimento la tua preferenza. In base al numero di debiti e quando hai espresso le tue preferenze sarai allocato a dei corsi che hai scelto',
            ],
            [
                'Se non esprimo alcuna preferenza sui corsi di potenziamento?',
                'Ti saranno assegnati dei corsi in modo casuali a cui sarai obbligato a partecipare',
            ],
            [
                'E se i corsi che voglio fare sono già pieni?',
                'Ti saranno assegnati dei corsi in modo casuali a cui sarai obbligato a partecipare. Per questo è importante scegliere con cura le preferenze dei corsi',
            ],
            [
                'Quando saprò a quali corsi posso partecipare?',
                'Quando vedrai il tuo orario definitivo della settimana',
            ],
            [
                'Devo studiare per verifiche durante la settimana?',
                'Durante la Viga Special Week non ci saranno verifiche o interrogazioni con voti validi per lo scrutinio. Le verifiche riprenderanno dopo la settimana di recupero.',
            ],
            [
                'Le attività fuori da scuola sono obbligatorie?',
                "Sì. Se sei iscritto a un'attività che si svolge fuori dall'istituto (palestra, biblioteca, Croce Bianca, ecc.), devi partecipare come a una normale lezione. Sarai sempre accompagnato da docenti della scuola",
            ],
        ];

        foreach ($faqs as [$question, $answer]) {
            Faq::firstOrCreate(['question' => $question], ['answer' => $answer]);
        }
    }
}
