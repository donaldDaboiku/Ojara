import { numberTokenAccuracy, percentile, scoreExtraction, summarize, wordErrorRate } from './metrics.js';

export const STUDY_MINIMUM = { utterances: 200, speakers: 5, providers: ['openai', 'google'] };

export const THRESHOLDS = {
  intent_accuracy: 0.95,
  silent_error_rate: 0.03,
  quantity_accuracy: 0.92,
  customer_accuracy: 0.85,
  latency_p50_ms: 6000,
};

export const FALLBACK = 'Typing form as primary and voice as assistive, a narrower command grammar, or a different provider.';

export function scoreRow(row, dictionary) {
  const truth = { ...row.ground_truth, ambiguous: row.ground_truth?.ambiguous === true || row.ambiguous === true };
  const withDictionary = row.extraction_with_dictionary ?? null;
  const plain = row.extraction ?? null;
  return {
    ...row,
    word_error_rate: row.reference_transcript && row.transcript
      ? wordErrorRate(row.reference_transcript, row.transcript)
      : null,
    number_token_accuracy: row.reference_transcript && row.transcript
      ? numberTokenAccuracy(row.reference_transcript, row.transcript)
      : null,
    score: scoreExtraction(truth, withDictionary, dictionary),
    score_without_dictionary: scoreExtraction(truth, plain, null),
  };
}

function byLanguageAndCondition(scored) {
  const groups = new Map();
  for (const row of scored) {
    const key = `${row.provider}|${row.language}|${row.condition}`;
    const list = groups.get(key) ?? [];
    list.push(row);
    groups.set(key, list);
  }
  return Object.fromEntries([...groups].map(([key, list]) => [key, summarize(list)]));
}

export function prepareReport(rows, { audioExists, dictionary, minimum = STUDY_MINIMUM } = {}) {
  const exists = audioExists ?? (() => false);
  const backed = (rows ?? []).filter((row) => row.audio_present === true && exists(row));
  if (backed.length === 0) {
    return {
      status: 'blocked',
      go: null,
      reason: 'No consented recordings have been scored. This is not a go or no-go.',
    };
  }
  const scored = backed.map((row) => scoreRow(row, dictionary));
  const byProvider = {};
  for (const provider of minimum.providers) {
    byProvider[provider] = summarize(scored.filter((row) => row.provider === provider));
  }
  const speakers = new Set(backed.map((row) => row.speaker_id)).size;
  const grouped = byLanguageAndCondition(scored);
  const missingProvider = minimum.providers.find((provider) => byProvider[provider].utterances < minimum.utterances);
  if (missingProvider || speakers < minimum.speakers) {
    return {
      status: 'incomplete',
      go: null,
      reason: `A go or no-go needs at least ${minimum.utterances} audio clips for each provider and ${minimum.speakers} speakers.`,
      speakers,
      by_provider: byProvider,
      by_provider_language_condition: grouped,
    };
  }
  const named = backed.filter((row) => row.ground_truth?.customer);
  if (named.some((row) => row.extraction_with_dictionary == null)) {
    return {
      status: 'incomplete',
      go: null,
      reason: 'Named-party clips still need the with-dictionary extraction.',
      speakers,
      by_provider: byProvider,
      by_provider_language_condition: grouped,
    };
  }
  const failures = [];
  for (const [provider, metrics] of Object.entries(byProvider)) {
    if (metrics.intent_accuracy == null || metrics.intent_accuracy < THRESHOLDS.intent_accuracy) failures.push(`${provider} intent`);
    if (metrics.silent_error_rate == null || metrics.silent_error_rate > THRESHOLDS.silent_error_rate) failures.push(`${provider} silent error`);
    if (metrics.quantity_accuracy == null || metrics.quantity_accuracy < THRESHOLDS.quantity_accuracy) failures.push(`${provider} quantity`);
    if (metrics.customer_accuracy == null || metrics.customer_accuracy < THRESHOLDS.customer_accuracy) failures.push(`${provider} customer`);
    if (metrics.latency_p50_ms == null || metrics.latency_p50_ms > THRESHOLDS.latency_p50_ms) failures.push(`${provider} latency`);
  }
  return {
    status: 'complete',
    go: failures.length === 0,
    failures,
    fallback: failures.length === 0 ? null : FALLBACK,
    thresholds: THRESHOLDS,
    by_provider: byProvider,
    by_provider_language_condition: grouped,
    silent_error_clips: scored.filter((row) => row.score.silent_error).map((row) => row.clip_id),
    latency_note: 'Median latency is measured on the machine that ran the provider calls.',
  };
}

export { percentile };
