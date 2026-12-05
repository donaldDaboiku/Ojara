import { readFileSync } from 'node:fs';
import { INTENTS } from './extract/schema.js';

const AMOUNT = /^\d+\.\d{4}$/;

export function loadPrompts(filePath) {
  const prompts = JSON.parse(readFileSync(filePath, 'utf8'));
  const errors = validatePrompts(prompts);
  if (errors.length > 0) throw new Error(errors.join('\n'));
  return prompts;
}

export function validatePrompts(prompts) {
  const errors = [];
  if (!Array.isArray(prompts)) return ['Corpus must be an array'];
  const ids = new Set();
  for (const prompt of prompts) {
    if (ids.has(prompt.id)) errors.push(`Duplicate id ${prompt.id}`);
    ids.add(prompt.id);
    if (!INTENTS.includes(prompt.intent)) errors.push(`${prompt.id} has an unknown intent`);
    if (!['nigerian_english', 'pidgin'].includes(prompt.language)) errors.push(`${prompt.id} has an unknown language`);
    if (prompt.status != null && prompt.status !== 'unrecorded') errors.push(`${prompt.id} must stay unrecorded in the repo`);
    if (prompt.audio || prompt.audio_file) errors.push(`${prompt.id} must not reference audio`);
    if (!prompt.prompt || prompt.ground_truth?.intent !== prompt.intent) errors.push(`${prompt.id} ground truth intent does not match`);
    if (prompt.ground_truth?.amount != null && !AMOUNT.test(prompt.ground_truth.amount)) {
      errors.push(`${prompt.id} amount must be a 4-decimal string`);
    }
  }
  return errors;
}
