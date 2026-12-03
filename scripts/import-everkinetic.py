"""Import reviewed matching Everkinetic poses from a local checkout; no arbitrary substitutes."""
import argparse, json, pathlib, subprocess, tempfile

ROOT = pathlib.Path(__file__).resolve().parents[1]
DEST = ROOT / 'data/demonstrations'
# Explicit movement matches; entries without two published poses are skipped.
MATCH = {
    'Pec Deck Fly': 'butterfly-machine',
    'Lever Seated Shoulder Press': 'seated-shoulder-press-machine',
    'Lever Incline Hammer Chest Press': 'incline-chest-press',
    'Wide Grip Cable Lat Pulldown': 'wide-grip-lat-pull-down',
}

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('checkout', type=pathlib.Path, help='Local checkout of https://github.com/everkinetic/data')
    args = parser.parse_args()
    dist = args.checkout / 'dist'
    records = {e['name']: e for e in json.loads((dist/'exercises.json').read_text(encoding='utf-8'))}
    index_path = DEST/'index.json'
    index = json.loads(index_path.read_text(encoding='utf-8'))
    for name, slug in MATCH.items():
        if name in index:
            continue
        record = records.get(slug, {})
        poses = record.get('png', [])
        if len(poses) != 2 or not all((dist/p).is_file() for p in poses):
            print('ABSENT:', name); continue
        key = 'ek-' + record['id']
        with tempfile.TemporaryDirectory() as tmp:
            tmp = pathlib.Path(tmp)
            for i, pose in enumerate(poses):
                subprocess.run(['ffmpeg','-v','error','-y','-i',str(dist/pose),'-vf','scale=640:480:force_original_aspect_ratio=decrease,pad=640:480:(ow-iw)/2:(oh-ih)/2:white,format=yuv420p','-frames:v','1',str(tmp/f'{i}.jpg')],check=True)
            # Two genuine poses, held for 1.5 s each; no invented intermediate anatomy.
            subprocess.run(['ffmpeg','-v','error','-y','-loop','1','-t','1.5','-i',str(tmp/'0.jpg'),'-loop','1','-t','1.5','-i',str(tmp/'1.jpg'),'-filter_complex','[0:v]fps=24,setsar=1,split=2[a][c];[1:v]fps=24,setsar=1,split=2[b][d];[a][b][c][d]concat=n=4:v=1:a=0[v]','-map','[v]','-c:v','libx264','-pix_fmt','yuv420p','-movflags','+faststart',str(tmp/'demo.mp4')],check=True)
            (DEST/(key+'.jpg')).write_bytes((tmp/'0.jpg').read_bytes())
            (DEST/(key+'.mp4')).write_bytes((tmp/'demo.mp4').read_bytes())
        index[name] = key
        index_path.write_text(json.dumps(index, ensure_ascii=False, indent=2, sort_keys=True)+'\n',encoding='utf-8')
        print('IMPORTE:', name)
    guides = json.loads((ROOT/'data/catalogues/machines-salle.json').read_text(encoding='utf-8'))
    for guide in guides:
        if guide['name'] not in index: print('A COMPLETER:',guide['name'])
if __name__ == '__main__': main()
