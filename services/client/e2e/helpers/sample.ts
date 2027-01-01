import { createHash, randomUUID } from 'crypto';
import {
  existsSync,
  mkdirSync,
  readFileSync,
  renameSync,
  writeFileSync,
} from 'fs';
import os from 'os';
import path from 'path';

import recipes from '../../../api/tests/fixtures/videos.json' with { type: 'json' };
import { output } from './container';

export type Sample = keyof typeof recipes;

const script = `work=$(mktemp -d) && trap 'rm -r "$work"' EXIT && cd "$work" && eval "$0" && cat "$1"`;

const directory = path.join(
  os.tmpdir(),
  `slink-videos-${createHash('sha1').update(JSON.stringify(recipes)).digest('hex')}`,
);

export function sample(name: Sample): Buffer {
  const file = path.join(directory, name);

  if (!existsSync(file)) {
    const draft = `${file}.${randomUUID()}`;
    const bytes = output('sh', '-c', script, recipes[name], name);
    mkdirSync(directory, { recursive: true });
    writeFileSync(draft, bytes);
    renameSync(draft, file);
  }

  return readFileSync(file);
}
