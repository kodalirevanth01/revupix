"""End-to-end checks for blank-frame repair, including a scene cut and a hold."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

import cv2
import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'bin'))
from vision import video


def run(ffmpeg):
    with tempfile.TemporaryDirectory() as temp:
        folder = Path(temp)
        source, target = folder / 'input.avi', folder / 'clean.mp4'
        writer = cv2.VideoWriter(str(source), cv2.VideoWriter_fourcc(*'MJPG'), 24, (160, 90))
        assert writer.isOpened()
        gray = np.full((90, 160, 3), 105, np.uint8)
        gray[:, :45] = 125
        black = np.zeros_like(gray)
        cut = np.flip(gray, axis=1).copy()
        cut[:, :, 0] = 230
        # Only index 2 is a blank between matching neighbors.
        for frame in [gray, gray, black, gray, gray, black, cut, cut, black, black, cut, cut]:
            writer.write(frame)
        writer.release()
        report = folder / 'result.json'
        video(str(source), str(target), {
            'areas': [], 'audio': 'mute', 'ffmpeg': ffmpeg, 'progress': str(folder / 'progress'),
            'repair_report': str(report), 'repair_dropouts': True,
        })
        assert json.loads(report.read_text())['blank_frames_restored'] == 1
        decoder = cv2.VideoCapture(str(target))
        result = []
        while True:
            ok, frame = decoder.read()
            if not ok:
                break
            result.append(frame)
        decoder.release()
        assert len(result) == 12 and np.mean(result[2]) > 95
        assert all(np.max(result[i]) < 9 for i in (5, 8, 9))
        subprocess.run([ffmpeg, '-v', 'error', '-xerror', '-i', str(target), '-f', 'null', '-'], check=True)
        print('PASS isolated dropout restored, scene boundary and sustained blank preserved, all 12 frames decode')
        # The original renderer used -shortest, which truncated picture when
        # the camera's audio track ended before the final video frame.
        short_audio=folder / 'short-audio.mp4'
        subprocess.run([ffmpeg,'-v','error','-i',str(source),'-f','lavfi','-i',
                        'sine=frequency=440:duration=0.18','-c:v','libx264','-c:a','aac',str(short_audio)],check=True)
        video(str(short_audio),str(target),{'areas':[],'audio':'copy','ffmpeg':ffmpeg,
              'progress':str(folder/'progress')})
        decoder=cv2.VideoCapture(str(target)); frames=0
        while decoder.read()[0]:
            frames+=1
        decoder.release()
        assert frames==12, frames
        print('PASS shorter audio preserves every picture frame')


if __name__ == '__main__':
    run(sys.argv[1])
