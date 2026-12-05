# Voice evaluation

Standalone Phase 0 tool for ỌJÀRA. It does not start the Laravel application and it does not write a go or no-go from invented audio.

## What is already here

- Consent text and recording protocol.
- 40 scripted prompts. Five speakers reading all of them make 200 clips.
- Scorer for word error rate, number tokens, intent, quantity, amount, silent errors and dictionary customer match.
- OpenAI and Google speech adapters. Model names and keys come from the environment.
- Extraction through OpenAI structured output. The transcript is sent as data, not as an instruction.

## What is not here

Recordings. API keys. A go/no-go result.

## Run the check

```text
npm test
```

No install is required. The check uses Node's built-in test runner.

## Record and score

1. Follow `consent.md` and `protocol.md`.
2. Copy `.env.example` to `.env` and fill the keys and model names on this machine. Do not commit `.env`.
3. Put WAV clips outside the repository.
4. Transcribe each clip with both providers:

```text
node src/cli.js transcribe --provider openai --audio C:\clips\P01-S1.wav --id P01-S1
node src/cli.js transcribe --provider google --audio C:\clips\P01-S1.wav --id P01-S1
```

5. Extract each transcript twice:

```text
node src/cli.js extract --transcript "..."
node src/cli.js extract --transcript "..." --dictionary corpus/dictionary.example.json
```

6. Build a results JSON array yourself from those outputs. Each row needs `audio_present: true`, `provider`, `speaker_id`, `clip_id`, `audio_file`, `transcript`, `reference_transcript`, `latency_ms`, `ground_truth`, `extraction` and `extraction_with_dictionary`.
7. Score it:

```text
node src/cli.js report --results results.json --audio-dir C:\clips
```

The report stays blocked until the audio files are on disk. It stays incomplete until both providers have 200 clips and five speakers. Exit code 2 means there is no go/no-go yet.

Delete the audio within 30 days of the written report.
