# Phase 0 status

30 November 2026

Phase 0 is not complete. There is no go/no-go. The owner started Phase 1 foundation work anyway. Voice product work is still closed. Typing is the path in the application.

## Done

- Consent text, recording protocol, 40 scripted prompts and a 200-clip roster.
- Speech adapters for OpenAI and Google Cloud Speech-to-Text. Model names and keys stay in the environment.
- Extraction request that sends the transcript as data.
- Scorer for intent, quantity, amount, silent errors, dictionary customer match, word error rate and number tokens.
- Report command that stays blocked when audio files are absent.

## Not done

- Five speakers have not recorded the 200 clips.
- Neither provider has been called on real audio.
- No accuracy, latency or cost figures exist.

## Test actually run

Command: `npm test` in `tools/voice-eval`.

```text
✔ number phrases used by the corpus parse to decimal strings (1.8545ms)
✔ corpus kit is unrecorded and covers the study design (1.938ms)
✔ silent error fixtures (0.5427ms)
✔ dictionary alias matches the customer and the plain name does not need it (0.1407ms)
✔ a report without audio is blocked and a short study cannot go (0.838ms)
✔ threshold decision uses both providers and refuses a silent-error study (13.3406ms)
✔ provider calls keep secrets out of errors and treat transcript text as data (26.5054ms)
✔ roster command prints 200 unrecorded clips (120.9356ms)
ℹ tests 8
ℹ pass 8
ℹ fail 0
```

The threshold test uses generated rows inside the test. It checks the arithmetic. It is not a study result.

## Next

Collect consented WAV recordings using `tools/voice-eval/protocol.md`, run both providers, and only then write the go/no-go report.
