import { readFileSync } from 'node:fs';
import { divDecimal, estimateCostUsd } from './score/metrics.js';

export function readWav(buffer) {
  if (buffer.toString('ascii', 0, 4) !== 'RIFF' || buffer.toString('ascii', 8, 12) !== 'WAVE') {
    throw new Error('Only WAV audio is accepted');
  }
  let offset = 12;
  let format = null;
  let data = null;
  while (offset + 8 <= buffer.length) {
    const id = buffer.toString('ascii', offset, offset + 4);
    const size = buffer.readUInt32LE(offset + 4);
    const start = offset + 8;
    if (id === 'fmt ') {
      format = {
        audioFormat: buffer.readUInt16LE(start),
        channels: buffer.readUInt16LE(start + 2),
        sampleRate: buffer.readUInt32LE(start + 4),
        bitsPerSample: buffer.readUInt16LE(start + 14),
      };
    } else if (id === 'data') {
      data = buffer.subarray(start, start + size);
    }
    offset = start + size + (size % 2);
  }
  if (!format || !data) throw new Error('WAV is missing fmt or data');
  if (format.audioFormat !== 1) throw new Error('WAV must be PCM');
  const bytesPerSample = format.bitsPerSample / 8;
  const denom = BigInt(format.sampleRate * format.channels * bytesPerSample);
  const durationSeconds = divDecimal(BigInt(data.length).toString(), denom.toString(), 6);
  return { format, data, durationSeconds };
}

export function loadWav(filePath) {
  return readWav(readFileSync(filePath));
}

export function costFor(durationSeconds, usdPerMinute) {
  // ponytail: cost is a provider estimate rounded to 6 decimal USD, not ledger money
  return estimateCostUsd(durationSeconds, usdPerMinute);
}
