<?php

return [
    'team_validation' => [
        'name.unique' => 'A team with this name already exists.',
        'name' => 'Enter a team name up to 50 characters long.',
        'tag' => 'Use 1 to 8 English letters or digits for the team tag.',
        'game_id' => 'Choose a game from the list.',
        'logo' => 'Upload a PNG or JPEG up to 2 MB and 2048 × 2048 pixels.',
        'logo.prohibited_if' => 'Choose whether to replace or remove the team logo.',
        'remove_logo' => 'Choose whether to remove the team logo.',
    ],
    'logo_failed' => 'Could not save the team logo. Please try again.',
    'account_blocked' => 'This account has been blocked.',
    'team_blocked' => 'This team has been blocked.',
    'captain_only' => 'Only the captain can invite players.',
    'manage_only' => 'Only the captain can manage this team.',
    'captain_required' => 'The captain must stay on the team.',
    'game_locked' => 'The game cannot change while this team has current or past competition registrations.',
    'invite_to' => 'Enter the player’s email address or account ID.',
    'user_missing' => 'No matching account found.',
    'already_member' => 'This player is already on the team.',
    'already_invited' => 'This player already has an invitation to this team.',
    'roster_conflict' => 'You already represent another team in this competition.',
    'follow_missing' => 'This entry cannot be followed.',
    'admin_only' => 'Administrator access is required.',
    'self_block' => 'You cannot block your own account.',
    'admin_granted' => 'Granted administrator access to :name.',
];
