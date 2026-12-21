<?php

return [
    'team_validation' => [
        'name.unique' => 'Drużyna o tej nazwie już istnieje.',
        'name' => 'Podaj nazwę drużyny o długości do 50 znaków.',
        'tag' => 'Tag może mieć od 1 do 8 liter alfabetu angielskiego lub cyfr.',
        'game_id' => 'Wybierz grę z listy.',
        'logo' => 'Dodaj logo w formacie PNG lub JPEG, do 2 MB i 2048 × 2048 pikseli.',
        'logo.prohibited_if' => 'Wybierz, czy chcesz zastąpić logo, czy je usunąć.',
        'remove_logo' => 'Wybierz, czy chcesz usunąć logo drużyny.',
    ],
    'logo_failed' => 'Nie udało się zapisać logo. Spróbuj ponownie.',
    'account_blocked' => 'To konto jest zablokowane.',
    'team_blocked' => 'Ta drużyna jest zablokowana.',
    'captain_only' => 'Tylko kapitan może zapraszać graczy.',
    'manage_only' => 'Tylko kapitan może zarządzać drużyną.',
    'captain_required' => 'Kapitan musi pozostać w drużynie.',
    'game_locked' => 'Nie można zmienić gry, gdy drużyna ma zgłoszenie do obecnych lub zakończonych rozgrywek.',
    'invite_to' => 'Podaj adres e-mail albo numer konta gracza.',
    'user_missing' => 'Nie znaleziono takiego konta.',
    'already_member' => 'Ten gracz jest już w drużynie.',
    'already_invited' => 'Ten gracz ma już zaproszenie do drużyny.',
    'roster_conflict' => 'Reprezentujesz już inną drużynę w tych samych rozgrywkach.',
    'follow_missing' => 'Nie można obserwować tej pozycji.',
    'admin_only' => 'Potrzebujesz uprawnień administratora.',
    'self_block' => 'Nie możesz zablokować własnego konta.',
    'admin_granted' => 'Przyznano uprawnienia administratora użytkownikowi :name.',
];
