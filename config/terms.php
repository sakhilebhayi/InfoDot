<?php

/*
| The notice to existing members about new terms (owner, 2026-12-29). The terms promise it: people who were members before `changed_on`
| move to the new version `days` days after InfoDot emails them. Nothing is sent until someone runs `terms:notice --send`.
*/
return [
    'version' => '2026-12-29',
    'changed_on' => '2026-12-29',
    'days' => 14,
];
