import { randomBytes, randomInt } from 'crypto';
import path from 'path';

import { type Sample, sample } from './sample';

const limits = { token: 16, retimed: 128, jitter: 32 } as const;

const encoder = { text: 'x264 - core', offset: 12 } as const;

const elements = {
  masters: new Set([0x18538067, 0x1f43b675, 0xa0]),
  blocks: new Set([0xa1, 0xa3]),
};

function integer(data: Buffer, offset: number) {
  const length = Math.clz32(data[offset]) - 23;
  const rest = data.subarray(offset + 1, offset + length);
  const read = (first: number) =>
    rest.reduce((total, byte) => total * 256 + byte, first);

  return {
    length,
    id: read(data[offset]),
    size: read(data[offset] & (0xff >> length)),
  };
}

function blocks(data: Buffer): number[] {
  const starts: number[] = [];
  let offset = 0;

  while (offset < data.length) {
    const { id, length } = integer(data, offset);
    const coded = integer(data, offset + length);
    const start = offset + length + coded.length;

    if (elements.masters.has(id)) {
      offset = start;
      continue;
    }

    if (elements.blocks.has(id)) {
      starts.push(start);
    }

    offset = start + coded.size;
  }

  return starts;
}

function retag(data: Buffer): void {
  const found = data.indexOf(encoder.text);

  if (found < 0) {
    throw new Error('A unique copy of an MP4, M4V or MOV needs an x264 stream');
  }

  const token = randomBytes(limits.token / 2).toString('hex');
  data.write(token, found + encoder.offset, 'ascii');
}

function retime(data: Buffer): void {
  const later = blocks(data).slice(1, limits.retimed + 1);

  if (later.length === 0) {
    throw new Error('A unique copy of a WebM or MKV needs at least two blocks');
  }

  for (const block of later) {
    const at = block + integer(data, block).length;
    data.writeInt16BE(data.readInt16BE(at) + randomInt(limits.jitter), at);
  }
}

export const containers = {
  '.webm': { type: 'video/webm', alter: retime },
  '.mp4': { type: 'video/mp4', alter: retag },
  '.mov': { type: 'video/quicktime', alter: retag },
  '.m4v': { type: 'video/x-m4v', alter: retag },
  '.mkv': { type: 'video/matroska', alter: retime },
} as const;

export function createUniqueVideo(fixture: Sample): {
  buffer: Buffer;
  name: string;
  type: string;
} {
  const extension = path.extname(fixture) as keyof typeof containers;
  const { type, alter } = containers[extension];
  const buffer = sample(fixture);
  alter(buffer);

  return {
    buffer,
    name: `e2e-${Date.now()}-${randomBytes(limits.token).toString('hex')}${extension}`,
    type,
  };
}
