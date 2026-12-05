import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { loadPrompts } from './corpus.js';
import { extractOpenAi } from './extract/openai.js';
import { transcribeGoogle, transcribeOpenAi } from './providers/speech.js';
import { prepareReport } from './score/report.js';
import { buildRoster } from './roster.js';

const root = dirname(fileURLToPath(import.meta.url));
const toolRoot = dirname(root);

function loadEnv(filePath) {
  try {
    const env = {};
    for (const line of readFileSync(filePath, 'utf8').split(/\r?\n/)) {
      const match = line.match(/^([A-Z0-9_]+)=(.*)$/);
      if (match) env[match[1]] = match[2];
    }
    return env;
  } catch {
    return {};
  }
}

function arg(name, args) {
  const index = args.indexOf(name);
  if (index < 0 || index + 1 >= args.length) return null;
  return args[index + 1];
}

function prompts() {
  return loadPrompts(join(toolRoot, 'corpus', 'prompts.json'));
}

const env = { ...loadEnv(join(toolRoot, '.env')), ...process.env };
const [command, ...args] = process.argv.slice(2);

if (command === 'roster') {
  process.stdout.write(`${JSON.stringify(buildRoster(prompts()), null, 2)}\n`);
} else if (command === 'transcribe') {
  const provider = arg('--provider', args);
  const audio = arg('--audio', args);
  const id = arg('--id', args);
  const run = provider === 'google' ? transcribeGoogle : provider === 'openai' ? transcribeOpenAi : null;
  if (!run || !audio || !id) {
    process.stderr.write('Usage: node src/cli.js transcribe --provider openai|google --audio file.wav --id P01-S1\n');
    process.exit(1);
  }
  const result = await run(audio, env);
  process.stdout.write(`${JSON.stringify({ clip_id: id, ...result }, null, 2)}\n`);
} else if (command === 'extract') {
  const transcript = arg('--transcript', args);
  const dictionaryPath = arg('--dictionary', args);
  if (!transcript) {
    process.stderr.write('Usage: node src/cli.js extract --transcript "..." [--dictionary file.json]\n');
    process.exit(1);
  }
  const dictionary = dictionaryPath ? JSON.parse(readFileSync(dictionaryPath, 'utf8')) : null;
  const result = await extractOpenAi(transcript, env, dictionary);
  process.stdout.write(`${JSON.stringify(result, null, 2)}\n`);
} else if (command === 'report') {
  const resultsPath = arg('--results', args);
  const audioDir = arg('--audio-dir', args);
  if (!resultsPath || !audioDir) {
    process.stderr.write('Usage: node src/cli.js report --results results.json --audio-dir path\n');
    process.exit(1);
  }
  const { existsSync, statSync } = await import('node:fs');
  const { join: joinPath } = await import('node:path');
  const rows = JSON.parse(readFileSync(resultsPath, 'utf8'));
  const report = prepareReport(rows, {
    audioExists(row) {
      const file = joinPath(audioDir, row.audio_file ?? `${row.clip_id}.wav`);
      return existsSync(file) && statSync(file).size >= 1000;
    },
  });
  process.stdout.write(`${JSON.stringify(report, null, 2)}\n`);
  if (report.status !== 'complete') process.exit(2);
} else {
  process.stderr.write('Commands: roster, transcribe, extract, report\n');
  process.exit(1);
}
