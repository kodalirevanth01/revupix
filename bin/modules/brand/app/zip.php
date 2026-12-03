<?php
// Streaming, store-only ZIP writer. Works without PHP's optional Zip extension.
function make_zip(array $files,string $target): void {
    $fp=fopen($target,'wb');if(!$fp)throw new RuntimeException('Could not create archive.');$central='';$count=0;
    try { foreach($files as $entry) {
        [$path,$name]=$entry;$size=filesize($path);if($size>0xffffffff||ftell($fp)>0xffffffff)fail('This archive exceeds 4 GB. Download the files individually.');
        $name=preg_replace('~[^a-zA-Z0-9_. -]~','_',$name);$crc=hexdec(hash_file('crc32b',$path));$offset=ftell($fp);
        $time=getdate();$dosTime=($time['hours']<<11)|($time['minutes']<<5)|(int)($time['seconds']/2);$dosDate=(($time['year']-1980)<<9)|($time['mon']<<5)|$time['mday'];
        fwrite($fp,pack('VvvvvvVVVvv',0x04034b50,20,0,0,$dosTime,$dosDate,$crc,$size,$size,strlen($name),0).$name);
        $in=fopen($path,'rb');stream_copy_to_stream($in,$fp);fclose($in);
        $central.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0,0,$dosTime,$dosDate,$crc,$size,$size,strlen($name),0,0,0,0,0,$offset).$name;$count++;
    }
    $offset=ftell($fp);if($offset+strlen($central)>0xffffffff)fail('Archive exceeds 4 GB.');fwrite($fp,$central);fwrite($fp,pack('VvvvvVVv',0x06054b50,0,0,$count,$count,strlen($central),$offset,0));
    }finally{fclose($fp);}
}
