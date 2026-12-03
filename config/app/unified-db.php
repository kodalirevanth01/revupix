<?php
declare(strict_types=1);
/** The embedded editor has its own table namespace inside the product database. */
function brand_tables(): array {
    static $tables;
    if ($tables === null) { preg_match_all('/CREATE TABLE IF NOT EXISTS (\w+)/',file_get_contents(__DIR__.'/../modules/brand/database/full_install.sql'),$m); $tables=$m[1]; }
    return $tables;
}
function brand_sql(string $sql): string {
    $tables=array_fill_keys(brand_tables(),true);
    // Preserve quoted values, comments and placeholders; only map SQL identifiers.
    $expect=false;$previous='';
    return preg_replace_callback('~\x27(?:\x27\x27|\\\\.|[^\x27\\\\])*\x27|"(?:""|\\\\.|[^"\\\\])*"|/\*.*?\*/|--[^\r\n]*|`[^`]+`|\b[A-Za-z_][A-Za-z_0-9]*\b|[(),;]~s',static function($m)use($tables,&$expect,&$previous){
        $t=$m[0];$name=trim($t,'`');$upper=strtoupper($name);$out=$t;
        if($expect){if(in_array($upper,['IF','NOT','EXISTS'],true))return $t;$expect=false;if(isset($tables[$name]))$out='`brand_'.$name.'`';}
        if(in_array($upper,['FROM','JOIN','INTO','REFERENCES','TABLE'],true)||($upper==='UPDATE'&&$previous!=='KEY'))$expect=true;
        $previous=$upper;return $out;
    },$sql);
}
class BrandPDO extends PDO {
    public function prepare(string $query,array $options=[]): PDOStatement|false {return parent::prepare(brand_sql($query),$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false {return $fetchMode===null?parent::query(brand_sql($query)):parent::query(brand_sql($query),$fetchMode,...$fetchModeArgs);}
    public function exec(string $statement): int|false {return parent::exec(brand_sql($statement));}
}
