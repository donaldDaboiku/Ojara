import { assertExtraction, extractionMessages, extractionSchema } from './schema.js';

function redact(text, secret) {
  return String(text).split(secret).join('[redacted]').slice(0, 500);
}

export async function extractOpenAi(transcript, env, dictionary, fetchImpl = fetch) {
  const key = env.OPENAI_API_KEY;
  const model = env.OPENAI_EXTRACT_MODEL;
  if (!key) throw new Error('Set OPENAI_API_KEY');
  if (!model) throw new Error('Set OPENAI_EXTRACT_MODEL');
  const response = await fetchImpl('https://api.openai.com/v1/chat/completions', {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${key}`,
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({
      model,
      messages: extractionMessages(transcript, dictionary),
      response_format: {
        type: 'json_schema',
        json_schema: { name: 'ojara_extraction', strict: true, schema: extractionSchema },
      },
    }),
    signal: AbortSignal.timeout(60000),
  });
  const bodyText = await response.text();
  if (!response.ok) throw new Error(`Extraction request failed (${response.status}): ${redact(bodyText, key)}`);
  const payload = JSON.parse(bodyText);
  const content = payload.choices?.[0]?.message?.content;
  if (!content) throw new Error('Extraction response had no content');
  return assertExtraction(JSON.parse(content));
}
