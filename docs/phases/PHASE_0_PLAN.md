# Phase 0 plan — voice and extraction evaluation

Status: **approved and started.** The evaluation tool is in `tools/voice-eval/`. No recordings have been scored. This phase is not complete, and Phase 1 has not started.

Phase 0 runs first. Phase 1 does not start until this phase is complete and the owner approves the gate report. Complete means a factual go/no-go from real recordings, or a fallback the owner accepts. Phase 6 does not start on a skipped evaluation.

## Goal

Measure whether speech-to-text plus structured extraction is accurate enough on Nigerian English and Pidgin trader speech, in quiet rooms and in noisy shops, before the voice product is designed.

## What will be built

A standalone tool in `tools/voice-eval/`. It does not boot Laravel and does not write to the ỌJÀRA database.

```text
tools/voice-eval/
  README.md                 how to run, how consent works
  consent.md                speaker consent text
  protocol.md               recording instructions
  corpus/template.json      ground-truth shape, no audio
  prompts/                  utterance prompts for speakers
  src/providers/            speech provider interface and two adapters
  src/extract/              transcript to JSON Schema
  src/score/                field scores, silent errors, latency, cost
  fixtures/                 text-only extraction cases for the scorer
  report/                   generated after a real run, gitignored if it contains speaker data
```

Audio files stay outside the repository. `.gitignore` rejects `wav`, `mp3`, `m4a` and `webm` under this tool.

## Corpus

At least 200 utterances, at least five speakers, collected only after the speaker accepts `consent.md`.

Each clip covers one of: sale, purchase, expense, customer payment, debt query, stock query, daily sales query.

Conditions: quiet room, busy shop, market noise.

Languages: Nigerian English and Pidgin.

Number styles include "five thousand", "5k", "two hundred and fifty", "half", "N45,000", and mixed units.

Ground truth per clip:

```json
{
  "intent": "sale",
  "items": [{"name": "rice", "quantity": "2", "unit": "bag"}],
  "amount": "45000.0000",
  "amount_type": "total",
  "customer": "Ada",
  "payment_status": "partial"
}
```

Amounts in ground truth are decimal strings.

The harness flags ambiguity. "5,000" with no cue for unit price versus line total is ambiguous, not a silent success.

## Providers

- Interface: transcribe audio, return text, duration and token or minute usage.
- Adapter 1: OpenAI's current transcription model. Model name from the environment.
- Adapter 2: Google Cloud Speech-to-Text, unless open item O1 is overridden.

For each clip the harness records transcript, word error rate, number-token accuracy, latency and estimated cost.

Extraction uses schema-constrained structured output. It runs twice: without business context, and with a dictionary of product names, customer aliases and usual prices.

## Thresholds

| Metric | Target |
| --- | --- |
| Intent accuracy | 95% or higher |
| Silent error rate (amount or quantity wrong and not flagged) | 3% or lower |
| Quantity correct | 92% or higher |
| Customer match, top result, with dictionary | 85% or higher |
| Median end-to-end latency on 4G | 6 seconds or lower |

If a threshold is missed, the report proposes one fallback: typing as the primary path and voice as assistive, a narrower command grammar, or a different provider. The fallback is a recommendation. The owner decides.

## Human work this phase cannot do itself

1. Approve the consent text and the 30-day audio deletion proposal (open item O5).
2. Recruit at least five speakers.
3. Record the clips in the three noise conditions.
4. Supply two provider API keys locally. Keys are not committed.

Until those recordings exist, the only automated check is the scorer against text fixtures. That check does not count as a go/no-go.

## Done when

- The tool runs locally on a fixture transcript and writes a score file.
- Consent, protocol and the ground-truth template are in the repo.
- A report from real audio exists, or the phase is explicitly blocked on collection.
- The gate report lists actual commands and output.
- Implementation stops for approval. Phase 1 stays closed until that approval.

## Not in this phase

Production application code, voice UI, invented clips, invented accuracy numbers, audio in git, secrets in git.
