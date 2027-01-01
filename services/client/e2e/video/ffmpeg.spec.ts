import { expect, test } from '@playwright/test';
import { execFileSync } from 'child_process';
import { stripVTControlCharacters } from 'util';

import { COMPOSE_PROJECT, slink } from '../helpers/slink';

const FIND = 'find /app -type f -name "$0"';

function compose(...args: string[]): string {
  return execFileSync('docker', ['compose', '-p', COMPOSE_PROJECT, ...args], {
    encoding: 'utf8',
    stdio: ['ignore', 'pipe', 'pipe'],
  });
}

function exec(user: 'root' | 'www-data', ...args: string[]): string {
  return compose('exec', '-T', '-u', user, 'slink', ...args);
}

function shell(script: string, target: string): string {
  return exec('root', 'sh', '-c', script, target);
}

function banner(binary: 'ffmpeg' | 'ffprobe'): string[] {
  const [line] = exec('www-data', binary, '-version').split('\n');

  return line.split(' ').slice(0, 3);
}

function release(): string {
  const [, , version = ''] = banner('ffmpeg');

  expect(version).toMatch(/^\d+(\.\d+)+$/);

  return version;
}

function codecs(flag: '-encoders' | '-decoders'): string[] {
  return exec('www-data', 'ffmpeg', '-hide_banner', flag)
    .split('\n')
    .map((line) => line.trim().split(/\s+/)[1]);
}

function engine(report: string): string[][] {
  const [, section = ''] =
    stripVTControlCharacters(report).split(/engine:\r?\n/);
  const [rows] = section.split(/\r?\n\r?\n/);

  return rows.split(/\r?\n/).map((row) => row.trim().split(/\s{2,}/));
}

test.describe('FFmpeg in the image', { tag: '@sc-1021' }, () => {
  test('ffmpeg and ffprobe run as www-data and report the same release', () => {
    const version = release();

    for (const binary of ['ffmpeg', 'ffprobe'] as const) {
      expect.soft(banner(binary)).toEqual([binary, 'version', version]);
    }
  });

  test('ffmpeg carries the codecs that videos and posters need', () => {
    const encoders = codecs('-encoders');
    const decoders = codecs('-decoders');

    expect(encoders).toContain('libwebp');
    expect(decoders).toEqual(
      expect.arrayContaining(['h264', 'hevc', 'prores', 'vp8', 'vp9']),
    );
    expect(
      decoders.filter((name) => ['libdav1d', 'libaom-av1'].includes(name)),
    ).not.toEqual([]);
  });

  test('the boot report at container start lists the FFmpeg version', () => {
    const version = release();
    const rows = engine(
      compose('logs', '--no-color', '--no-log-prefix', 'slink'),
    );

    expect(rows).toEqual([
      ['Container', expect.any(String)],
      ['PHP', expect.any(String)],
      ['Node', expect.any(String)],
      ['FFmpeg', version],
    ]);
  });
});

test.describe(
  'Boot report without a usable FFmpeg runtime file',
  { tag: ['@sc-1021', '@serial'] },
  () => {
    test.describe.configure({ mode: 'default' });

    const damage = {
      missing: 'mv "$0" "$0.aside"',
      empty: 'cp -p "$0" "$0.aside" && : > "$0"',
    } as const;

    for (const [state, script] of Object.entries(damage)) {
      test(`keeps the other engine rows when the file is ${state}`, () => {
        const version = release();
        const before = engine(slink('slink:boot'));

        expect(before).toContainEqual(['FFmpeg', version]);

        const files = shell(FIND, 'ffmpeg').split('\n').filter(Boolean);

        expect(files).not.toEqual([]);

        try {
          files.forEach((file) => shell(script, file));

          expect(engine(slink('slink:boot'))).toEqual(
            before.filter(([label]) => label !== 'FFmpeg'),
          );
        } finally {
          files.forEach((file) =>
            shell('[ ! -e "$0.aside" ] || mv "$0.aside" "$0"', file),
          );
        }
      });
    }
  },
);
