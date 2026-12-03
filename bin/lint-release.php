<?php
declare(strict_types=1);
/** Syntax validation only; application files are parsed, never included or executed. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__);$manifestPath=$root.'/BUILD_MANIFEST.json';
if(!is_file($manifestPath)){fwrite(STDERR,"Run this check from an extracted release containing BUILD_MANIFEST.json.\n");exit(2);}
$manifest=json_decode((string)file_get_contents($manifestPath),true);
if(!is_array($manifest['files']??null)){fwrite(STDERR,"Invalid release manifest.\n");exit(2);}
if(!function_exists('proc_open')){fwrite(STDERR,"PHP process execution is unavailable. Use the host's PHP syntax checker.\n");exit(2);}
$passed=0;$failed=0;
foreach(array_keys($manifest['files'])as $relative){
    if(!str_ends_with($relative,'.php'))continue;
    if(str_starts_with($relative,'/')||str_contains($relative,'..')||str_contains($relative,'\\')){fwrite(STDERR,"Invalid manifest path.\n");exit(2);}
    $process=proc_open([PHP_BINARY,'-l',$root.'/'.$relative],[0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root,null,['bypass_shell'=>true]);
    if(!is_resource($process)){fwrite(STDERR,"Could not start the PHP syntax checker.\n");exit(2);}
    $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
    if($code===0)$passed++;else{$failed++;fwrite(STDERR,$relative."\n".$out.$error);}
}
echo $passed." PHP files parsed successfully; ".$failed." failed.\n";
exit($failed?1:0);
