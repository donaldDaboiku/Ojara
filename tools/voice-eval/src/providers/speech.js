import { readFileSync } from 'node:fs';
import { costFor, loadWav } from '../wav.js';

function requireEnv(env, name) {
  if (!env[name]) throw new Error(`Set ${name}`);
  return env[name];
}

function redact(text, secrets) {
  let safe = String(text);
  for (const secret of secrets) {
    if (secret) safe = safe.split(secret).join('[redacted]');
  }
  return safe.slice(0, 500);
}

async function postJson(fetchImpl, url, options, secrets) {
  let response;
  try {
    response = await fetchImpl(url, { ...options, signal: AbortSignal.timeout(60000) });
  } catch (error) {
    throw new Error(redact(error.message, secrets));
  }
  const bodyText = await response.text();
  if (!response.ok) {
    throw new Error(`Provider request failed (${response.status}): ${redact(bodyText, secrets)}`);
  }
  return JSON.parse(bodyText);
}

export async function transcribeOpenAi(filePath, env, fetchImpl = fetch) {
  const key = requireEnv(env, 'OPENAI_API_KEY');
  const model = requireEnv(env, 'OPENAI_TRANSCRIBE_MODEL');
  const wav = loadWav(filePath);
  const file = readFileSync(filePath);
  const boundary = `ojara${Date.now()}`;
  const body = Buffer.concat([
    Buffer.from(`--${boundary}\r\nContent-Disposition: form-data; name="model"\r\n\r\n${model}\r\n`),
    Buffer.from(`--${boundary}\r\nContent-Disposition: form-data; name="file"; filename="clip.wav"\r\nContent-Type: audio/wav\r\n\r\n`),
    file,
    Buffer.from(`\r\n--${boundary}--\r\n`),
  ]);
  const started = Date.now();
  const payload = await postJson(fetchImpl, 'https://api.openai.com/v1/audio/transcriptions', {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${key}`,
      'Content-Type': `multipart/form-data; boundary=${boundary}`,
    },
    body,
  }, [key]);
  return {
    provider: 'openai',
    model,
    transcript: String(payload.text ?? ''),
    latency_ms: Date.now() - started,
    duration_seconds: wav.durationSeconds,
    estimated_cost_usd: costFor(wav.durationSeconds, env.OPENAI_TRANSCRIBE_USD_PER_MINUTE),
  };
}

export async function transcribeGoogle(filePath, env, fetchImpl = fetch) {
  const key = requireEnv(env, 'GOOGLE_SPEECH_API_KEY');
  const model = requireEnv(env, 'GOOGLE_SPEECH_MODEL');
  const wav = loadWav(filePath);
  const started = Date.now();
  const payload = await postJson(fetchImpl, `https://speech.googleapis.com/v1/speech:recognize?key=${encodeURIComponent(key)}`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      config: {
        encoding: 'LINEAR16',
        sampleRateHertz: wav.format.sampleRate,
        audioChannelCount: wav.format.channels,
        languageCode: 'en-NG',
        model,
      },
      audio: { content: Buffer.from(wav.data).toString('base64') },
    }),
  }, [key]);
  const transcript = (payload.results ?? [])
    .map((result) => result.alternatives?.[0]?.transcript ?? '')
    .join(' ')
    .trim();
  return {
    provider: 'google',
    model,
    transcript,
    latency_ms: Date.now() - started,
    duration_seconds: wav.durationSeconds,
    estimated_cost_usd: costFor(wav.durationSeconds, env.GOOGLE_SPEECH_USD_PER_MINUTE),
  };
}
