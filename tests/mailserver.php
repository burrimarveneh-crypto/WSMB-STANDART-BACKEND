<?php // Kleiner Mailserver zum Testen. Verschickt nichts, schreibt nur mit.
$s=stream_socket_server('tcp://127.0.0.1:' . $argv[2]); 
while($c=@stream_socket_accept($s,120)){ $l=''; $w=fn($t)=>fwrite($c,"$t\r\n"); $w('220-hallo'); $w('220 bereit');
 while(($z=fgets($c))!==false){ $z=rtrim($z); $l.="$z\n";
  if(str_starts_with($z,'EHLO')){ $w('250-test'); $w('250 AUTH LOGIN'); }
  elseif($z==='AUTH LOGIN'){ $w('334 VXNlcm5hbWU6'); $l.=fgets($c); $w('334 UGFzc3dvcmQ6'); $p=base64_decode(trim(fgets($c))); $w($p==='postfach-geheim'?'235 ok':'535 falsch'); }
  elseif(str_starts_with($z,'RCPT')) $w(str_contains($z,'ablehnen')?'550 nein':'250 ok');
  elseif($z==='DATA'){ $w('354 los'); while(($d=fgets($c))!==false && rtrim($d)!=='.') $l.=$d; $w('250 angenommen'); }
  elseif($z==='QUIT'){ $w('221 tschuess'); break; } else $w('250 ok'); }
 file_put_contents($argv[1],$l."=====\n",FILE_APPEND); fclose($c); }
