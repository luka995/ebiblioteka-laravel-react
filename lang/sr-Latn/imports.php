<?php

return [
    'status' => [
        'pending' => 'Priprema pregleda',
        'ready' => 'Spremno za uvoz',
        'processing' => 'U obradi',
        'completed' => 'Završeno',
        'completed_with_errors' => 'Završeno sa greškama',
        'failed' => 'Neuspešno',
        'cancelled' => 'Otkazano',
    ],

    'row_status' => [
        'pending' => 'Na čekanju',
        'processing' => 'U obradi',
        'imported' => 'Uvezeno',
        'failed' => 'Neuspešno',
    ],

    'failure_stages' => [
        'preparation' => 'Priprema',
        'processing' => 'Uvoz',
    ],

    'preparation_states' => [
        'queued' => 'Čeka obradu u pozadini',
        'preparing' => 'Priprema je u toku',
        'queued_stalled' => 'Priprema nije počela',
        'running_stalled' => 'Priprema je zapela',
        'ready' => 'Pregled je spreman',
        'failed' => 'Priprema nije uspela',
        'cancelled' => 'Otkazano',
    ],

    'preparation' => [
        'queued' => 'Uvoz je sačuvan i čeka obradu podataka u pozadini.',
        'preparing' => 'Priprema je u toku.',
        'queued_stalled' => 'Priprema nije počela. Pokušajte ponovo ili obavestite administratora sistema.',
        'running_stalled' => 'Priprema je zapela. Pokušajte ponovo ili obavestite administratora sistema.',
        'failed' => 'Priprema nije uspela.',
        'cancelled' => 'Uvoz je otkazan.',
    ],

    'errors' => [
        'preparation_not_retryable' => 'Priprema može da se pokrene ponovo samo za uvoz na čekanju ili neuspešan uvoz.',
        'cannot_retry_imported' => 'Uvoz koji već ima uvezene redove ne može ponovo u pripremu.',
    ],
];
