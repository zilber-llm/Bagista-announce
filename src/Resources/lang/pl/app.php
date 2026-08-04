<?php

return [
    'menu' => [
        'title' => 'Zapowiedzi',
    ],

    'admin' => [
        'title'            => 'Zapowiedzi',
        'heading'          => 'Zapowiedzi — newsletter „Powiadom o premierze”',
        'intro'            => 'Tutaj znajdują się produkty w statusie zapowiedzi (przełącznik „Coming soon / Wkrótce w sprzedaży” na produkcie). Dla każdego pokazano, ile osób zapisało się na powiadomienie. Kliknij „Utwórz newsletter”, zredaguj wiadomość i wyślij — trafi tylko do osób, których jeszcze nie powiadomiono.',
        'empty'            => 'Brak produktów w statusie zapowiedzi. Włącz przełącznik „Coming soon” na produkcie.',
        'subscribed'       => 'Zapisanych',
        'new'              => 'Nowych',
        'last_campaign'    => 'Ostatni newsletter',
        'compose'          => 'Utwórz newsletter',
        'modal_send_title' => 'Newsletter o premierze: :name',
        'recipients'       => 'Odbiorców: :count nowych',
        'also_sent'        => '(:count już otrzymało i nie otrzyma ponownie)',
        'subject'          => 'Temat',
        'body'             => 'Treść',
        'body_hint'        => 'Zwykły tekst: podziały wierszy zostaną zachowane. Oprawa wiadomości (nagłówek, logo, przycisk) zostanie dodana automatycznie, jak w pozostałych e-mailach sklepu.',
        'send_btn'         => 'Wyślij do :count odbiorców',
        'subs_open'        => 'Otwórz listę subskrybentów',
        'subs_title'       => 'Subskrybenci: :name',
        'subs_hint'        => 'Odznacz „Wysłano”, aby przywrócić adres do listy nowych — trafi do następnego newslettera. Zaznaczenie oznacza adres jako wysłany bez e-maila. Kliknij „Zapisz”, aby zastosować.',
        'col_date'         => 'Data',
        'col_email'        => 'E-mail',
        'col_sent'         => 'Wysłano',
        'save'             => 'Zapisz',

        'status' => [
            'queued'  => 'w kolejce',
            'sending' => 'wysyłanie…',
            'done'    => 'wysłano',
            'failed'  => 'błąd',
        ],

        'flash' => [
            'sent'             => 'Newsletter w kolejce: :count odbiorców. Status zaktualizuje się na tej stronie za kilka sekund.',
            'no_recipients'    => 'Brak nowych odbiorców — wszyscy już zostali powiadomieni.',
            'not_announcement' => 'Ten produkt nie jest zapowiedzią — nic nie wysłano.',
            'saved'            => 'Zapisano. Zmienionych rekordów: :count.',
        ],
    ],

    'shop' => [
        'soon_badge'       => 'Wkrótce w sprzedaży',
        'soon_text'        => 'Produkt wkrótce się ukaże. Zostaw e-mail — powiadomimy Cię, gdy będzie dostępny.',
        'soon_placeholder' => 'Twój e-mail',
        'soon_button'      => 'Powiadom o premierze',
        'soon_done'        => 'Dziękujemy! Powiadomimy Cię o premierze.',
        'soon_invalid'     => 'Podaj poprawny adres e-mail.',
        'soon_error'       => 'Coś poszło nie tak. Spróbuj ponownie.',
    ],

    'mail' => [
        'subject' => '„:name” jest już dostępny!',
        'title'   => '„:name” już w sprzedaży!',
        'text'    => 'Prosiłeś o powiadomienie — produkt jest już dostępny w sklepie. Kliknij poniżej, aby go otworzyć.',
        'button'  => 'Zobacz produkt',
    ],
];
