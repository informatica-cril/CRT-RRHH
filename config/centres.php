<?php

/*
| Centres de treball segons l'adreça IP interna (la xarxa de cada centre).
| Format: 'Nom del centre' => ['prefix.IP.'], p. ex. 'Centre X' => ['192.168.10.'].
| Si no hi ha cap centre configurat, totes les IP públiques surten com «Fora dels centres».
*/
return [
    'ips' => [
        'CRT' => ['192.168.3.'],
    ],
    'fora' => 'Fora dels centres',
];
