<?php

use Illuminate\Support\Facades\DB;

$m = DB::selectOne("SELECT id, channel, is_message_by_contact, `read`, value
                    FROM messages WHERE channel_message_id = 'wc_in_d86eb240-15ee-4763-adf8-1f013f3063b5'");
if ($m) {
    $rd = is_null($m->read) ? 'NULL' : $m->read;
    echo "Mensaje recien insertado #{$m->id}: read={$rd} value='{$m->value}'" . PHP_EOL;
    echo ($rd === 'NULL' || (int) $rd === 0)
        ? '=> CORRECTO: entra como NO leido (deberia sumar al badge)' . PHP_EOL
        : '=> BUG: entra como LEIDO (read=1) -> nunca cuenta como no leido' . PHP_EOL;
}

$unread = DB::selectOne('SELECT COUNT(*) c FROM messages WHERE `read` IS NULL OR `read` = 0')->c;
echo PHP_EOL . "unread_count (query del endpoint) = {$unread}" . PHP_EOL;
echo ($unread > 0)
    ? '=> El badge DEBERIA mostrar ' . $unread . PHP_EOL
    : '=> badge NO aparece (unread=0) <- aqui esta el problema' . PHP_EOL;
