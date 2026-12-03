<?php
declare(strict_types=1);

// Metadata-only contracts for the three additive stages. Do not bootstrap either
// application here: hosting readiness must also work on an incomplete database.
final class SchemaIndexConflict extends RuntimeException {}

function schema_stage_indexes(): array {
    return [
        'workspaces'=>[
            ['users','workspace_org_members',['org_id','org_role'],false],
            ['invitations','workspace_pending_invites',['org_id','used_at','revoked_at','expires_at'],false],
            ['brand_teams','workspace_org_teams',['org_id','archived_at'],false],
        ],
        'saas'=>[
            ['users','saas_demo_user',['demo_key'],true],
            ['organizations','saas_demo_organization',['demo_key'],true],
            ['saas_grants','PRIMARY',['id'],true],
            ['saas_grants','saas_grant_target',['target_type','target_id','revoked_at','expires_at'],false],
            ['saas_grants','saas_grant_owner',['granted_by','created_at'],false],
        ],
        'cloud'=>[
            ['cloud_storage_profiles','PRIMARY',['id'],true],
            ['cloud_storage_objects','PRIMARY',['id'],true],
            ['cloud_storage_objects','cloud_source_version',['profile_id','user_id','engine','resource_id','variant','source_version'],true],
            ['cloud_storage_objects','cloud_remote_key',['profile_id','object_key'],true],
            ['cloud_storage_objects','cloud_queue',['status','available_at','id'],false],
            ['cloud_storage_objects','cloud_account',['user_id','engine','resource_id','variant'],false],
            ['cloud_storage_objects','cloud_lifecycle',['lifecycle_checked_at','id'],false],
        ],
    ];
}

function schema_index_inventory(PDO $connection): array {
    $tables=[];
    foreach (schema_stage_indexes() as $definitions) foreach ($definitions as [$table]) $tables[$table]=true;
    $statement=$connection->prepare('SELECT TABLE_NAME,INDEX_NAME,COLUMN_NAME,NON_UNIQUE,SUB_PART,INDEX_TYPE,COLLATION FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('.implode(',',array_fill(0,count($tables),'?')).') ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX');
    $statement->execute(array_keys($tables));$indexes=[];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key=$row['TABLE_NAME'].'.'.$row['INDEX_NAME'];
        $indexes[$key]['columns'][]=$row['COLUMN_NAME'];
        $indexes[$key]['unique']=(int)$row['NON_UNIQUE']===0;
        $indexes[$key]['full_columns']=($indexes[$key]['full_columns']??true)&&$row['SUB_PART']===null;
        $indexes[$key]['btree']=($indexes[$key]['btree']??true)&&strtoupper((string)$row['INDEX_TYPE'])==='BTREE';
        $indexes[$key]['ascending']=($indexes[$key]['ascending']??true)&&($row['COLLATION']??'A')==='A';
    }
    return $indexes;
}

function schema_index_issues(array $inventory): array {
    $issues=[];
    foreach (schema_stage_indexes() as $stage=>$definitions) {
        $issues[$stage]=['missing'=>[],'conflicts'=>[]];
        foreach ($definitions as [$table,$name,$columns,$unique]) {
            $key=$table.'.'.$name;$actual=$inventory[$key]??null;
            if ($actual===null) $issues[$stage]['missing'][]=$key;
            elseif ($actual['columns']!==$columns || $actual['unique']!==$unique || !$actual['full_columns'] || !$actual['btree'] || !$actual['ascending']) $issues[$stage]['conflicts'][]=$key;
        }
    }
    return $issues;
}

function schema_index_conflicts(array $issues): array {
    $conflicts=[];foreach ($issues as $stage) array_push($conflicts,...$stage['conflicts']);return $conflicts;
}
function schema_stage_indexes_ready(PDO $connection,string $stage): bool {
    $issues=schema_index_issues(schema_index_inventory($connection));
    return isset($issues[$stage])&&!$issues[$stage]['missing']&&!$issues[$stage]['conflicts'];
}
function schema_index_conflict_message(array $conflicts): string {
    return 'Conflicting database index '.implode(', ',$conflicts).'. Its columns, order, uniqueness, prefix or type differ from this release. No conflicting index was replaced; review its definition before retrying the update.';
}

/** Add missing definitions only. Existing definitions are never dropped or replaced. */
function schema_repair_stage_indexes(PDO $connection): void {
    $issues=schema_index_issues(schema_index_inventory($connection));$conflicts=schema_index_conflicts($issues);
    if ($conflicts) throw new SchemaIndexConflict(schema_index_conflict_message($conflicts));
    foreach (schema_stage_indexes() as $stage=>$definitions) foreach ($definitions as [$table,$name,$columns,$unique]) {
        if (!in_array($table.'.'.$name,$issues[$stage]['missing'],true)) continue;
        $fields='`'.implode('`,`',$columns).'`';
        $statement=$name==='PRIMARY'?'ALTER TABLE `'.$table.'` ADD PRIMARY KEY ('.$fields.')':'CREATE '.($unique?'UNIQUE ':'').'INDEX `'.$name.'` ON `'.$table.'` ('.$fields.')';
        $connection->exec($statement);
    }
    foreach (schema_index_issues(schema_index_inventory($connection)) as $stage) {
        if ($stage['missing']||$stage['conflicts']) throw new SchemaIndexConflict('The database index repair is incomplete. Keep the application paused and retry the update.');
    }
}
