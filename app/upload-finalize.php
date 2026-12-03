<?php
declare(strict_types=1);

/** Call only while holding this upload's filesystem lock and after checking its current database status. */
function recover_partial_upload(array $media): string {
    $partial=media_path($media,'partial');
    clearstatcache(true,$partial);
    if(is_file($partial))return $partial;
    $source=media_path($media,'source');clearstatcache(true,$source);
    // A process/database interruption can happen after promotion but before the metadata commit.
    // Never move an already committed source back to a partial upload.
    if(($media['status']??'')==='uploading'&&is_file($source)&&(int)filesize($source)===(int)$media['expected_bytes']) {
        if(!@rename($source,$partial)) {
            error_log('Could not recover promoted upload for media '.(int)$media['id']);
            fail('Your complete upload is saved, but the server could not reopen it for validation. Ask the product owner to check storage permissions.',503);
        }
        clearstatcache(true,$partial);
    }
    return $partial;
}

/**
 * Validate before moving complete bytes. The caller owns the upload lock and supplies an atomic
 * metadata transaction. If its commit outcome is uncertain, preserve the promoted files;
 * recover_partial_upload() can reopen them only after a fresh uploading-state check.
 */
function finalize_uploaded_media(array $media,callable $commit): array {
    if(($media['status']??'')!=='uploading')fail('This upload is no longer open.',409);
    $partial=recover_partial_upload($media);
    clearstatcache(true,$partial);
    if(!is_file($partial)||(int)filesize($partial)!==(int)$media['expected_bytes']) {
        fail('Upload is incomplete. Select this file again to resume.');
    }
    $ready=array_merge($media,probe_media($partial));
    $source=media_path($ready,'source');$thumbnail=media_path($ready,'thumb');
    clearstatcache(true,$source);
    if(is_file($source)) {
        // Do not overwrite a second source whose database outcome has not been established.
        fail('A saved source already exists for this upload. Refresh its status before trying again.',409);
    }
    // Keep the temporary image private. It is never served as the published thumbnail.
    $pendingThumbnail=ROOT.'/storage/tmp/'.bin2hex(random_bytes(16)).'.upload-thumb.jpg';
    $promoted=false;$commitStarted=false;
    try {
        thumbnail($ready,$partial,$pendingThumbnail);
        clearstatcache(true,$pendingThumbnail);
        if(!is_file($pendingThumbnail)||filesize($pendingThumbnail)<1) {
            fail('The server could not prepare the file preview. Your upload is saved; ask the product owner to check FFmpeg and media storage.',503);
        }
        if(!@rename($partial,$source)) {
            error_log('Could not promote complete upload for media '.(int)$media['id']);
            fail('The server could not finalize the uploaded file. Your upload is saved; ask the product owner to check storage permissions and free disk space.',503);
        }
        $promoted=true;
        // This row is still uploading and cannot yet be rendered or exposed as a completed source.
        if(!@rename($pendingThumbnail,$thumbnail)) {
            error_log('Could not publish upload thumbnail for media '.(int)$media['id']);
            fail('The server could not save the file preview. Your upload is saved; ask the product owner to check thumbnail storage permissions.',503);
        }
        $commitStarted=true;
        $commit($ready);
        return array_replace($ready,['status'=>'ready','source_bytes'=>(int)$ready['expected_bytes'],'progress'=>0,'error'=>null]);
    } catch(Throwable $error) {
        // Before a database commit can have happened, put the same complete bytes back for resume.
        // Once a commit was attempted, leave the source intact even if the connection was lost.
        if($promoted&&!$commitStarted&&!is_file($partial)&&is_file($source)&&!@rename($source,$partial)) {
            error_log('Upload rollback retained complete source for media '.(int)$media['id']);
        }
        throw $error;
    } finally {
        if(is_file($pendingThumbnail))@unlink($pendingThumbnail);
    }
}
