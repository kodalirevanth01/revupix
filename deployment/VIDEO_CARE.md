# Video care

The studio automatically runs supported video care after upload. It can normalize timing, repair timestamp-related audio drift, smooth detected brightness flicker and stabilize cleanup in mostly static areas. Missing footage, arbitrary visual glitches and inferred lip-sync correction are outside its capabilities.

## Automatic workflow

Select files and sign in. Each completed upload queues detection and a bounded health check, followed by timing/audio repair and enhanced watermark cleanup. Brightness filtering is enabled only when the opening scan finds repeated luminance oscillation in a visually stable sample. No control selection is needed. Full-output decode verification must pass before success is recorded and a credit is charged.

The processing view shows real JPEG samples from cleaned frames, the current frame number and processing stage. Samples are capped at 640 pixels and updated about once per second in the browser; very short jobs may finish before a live image is displayed. These previews require the same account ownership as downloads and are removed when the job ends.

The result report states which actions ran and flags unreliable watermark detection or possible freezes. If no supported mark is found confidently, no region is erased. Optional **Fine-tune** retains the controls below, saved presets, manual audio adjustment and short previews for difficult files. Existing manual settings remain available through that workflow.

## What each control does

| Control | Processing | Limits |
| --- | --- | --- |
| Quick check | Reads stream metadata/frame timestamps and decodes the first 30 seconds, looking for decode warnings, uneven timing and potential freezes. | Reports exact scan coverage. Still shots and variable frame rates can be intentional. Does not automatically assess lip sync, blur, watermark artifacts or the rest of a long clip. |
| Smoother playback | Generates missing presentation timestamps where possible, drops corrupt packets and exports evenly timed frames. | Cannot reconstruct missing content or create missing motion. Damaged footage can still fail. Frame duplication/drop may be visible. |
| Repair audio timing | Resamples sound to follow timestamps and pads the tail so a shortened audio track does not truncate the picture. | Does not infer correct speech alignment. Outputs AAC; it does not preserve the original audio bitstream. |
| Audio adjustment | Moves sound from −5,000 to +5,000 milliseconds. Positive delays audio; negative moves it earlier. | Preview and listen. Early audio is trimmed and delayed audio can lose its tail at the end of the original clip. |
| Steadier watermark cleanup | Uses per-frame inpainting and mild temporal blending of the selected patch in mostly static scenes; skips blending at cuts or changed tracking rectangles. | Slower. Motion can still produce artifacts; cannot recover already blurred detail. It may differ visually from the standard delogo method. |
| Reduce brightness flicker | A five-frame luminance filter smooths brightness fluctuations across the whole video. | Can change intentional flashes and lighting changes. Does not automatically identify local watermark shimmer. |

Automatic uploads enable playback and audio timing repair, plus suitable detected flicker/cleanup stabilization. The optional manual editor retains its explicit settings. The original upload stays unchanged until the normal retention policy removes it. Temporary repair copies are private and removed after completion or failure. Repair preprocessing adds a video encode pass and needs extra temporary disk space; previews at later timestamps may need to process the prefix up to the end of the selected range. Enhanced/tracked cleanup uses the same prepared source as standard cleanup. Image processing ignores video-only controls.

FFmpeg filter behavior is documented in the official [fps](https://ffmpeg.org/ffmpeg-filters.html#fps), [aresample](https://ffmpeg.org/ffmpeg-filters.html#aresample) and [deflicker](https://ffmpeg.org/ffmpeg-filters.html#deflicker) documentation. This application also uses a small OpenCV heuristic for static-patch blending; no GPU or downloaded AI model is required for these controls.

## Deployment

Back up first, deploy v5 code, run `php bin/migrate-v5.php`, then restart the worker. The migration adds automatic processing reports and live-frame state, as well as the earlier health schema and preserves existing admin policies. Fresh installs and Docker initialization apply v5 automatically. Use an FFmpeg build with libx264, delogo, fps, aresample, apad, deflicker and freezedetect support.

Use [DEPLOY_HOSTING.md](DEPLOY_HOSTING.md) for hosting, SMTP, merchant configuration and acceptance checks. Run the included tests only on the isolated development database.
