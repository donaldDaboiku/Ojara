# Recording protocol

ỌJÀRA voice study · GITSYSTEMNG

## Before recording

1. Read `consent.md` and keep the speaker's answer with the date and speaker code.
2. Use only speaker codes S1 to S5 in file names. Do not put a personal name in the file name.
3. Ask the speaker to read the prompt as written. Nigerian English prompts stay in English. Pidgin prompts stay in Pidgin.
4. Tell the speaker not to add real customer names, phone numbers or addresses.

## What to record

There are 40 prompts in `corpus/prompts.json`. Each of the five speakers reads all 40. That is 200 clips.

The noise condition rotates. Prompt number `N` and speaker number `S` use condition index `(N + S) mod 3`:

| Index | Condition |
| --- | --- |
| 0 | Quiet room |
| 1 | Busy shop |
| 2 | Market noise |

`node src/cli.js roster` prints the 200 assignments. Follow that sheet.

## How to record

- WAV, PCM, mono, 16 kHz.
- One clip per assignment, shorter than 30 seconds.
- File name: `P01-S1.wav` matching `clip_id`.
- Keep the files in a folder outside git, then pass that folder to the tool. The repository ignores `wav`, `mp3`, `m4a` and `webm`.

## After recording

If the speaker did not say the script, edit `reference_transcript` in your results file to the words they actually said before you calculate word error rate. Change `ground_truth` only when the facts they said are different from the script.

Run both providers on every clip:

```text
node src/cli.js transcribe --provider openai --audio P01-S1.wav --id P01-S1
node src/cli.js transcribe --provider google --audio P01-S1.wav --id P01-S1
```

Then run extraction twice, once with `corpus/dictionary.example.json` and once without it.

On a purchase prompt, the `customer` field is the supplier named in the sentence. That is the person the customer-match score uses.

## Ground truth

Amounts are decimal strings. `amount_type` is `unit_price`, `total`, or empty when the sentence does not say which.

P08 is ambiguous on purpose: "5,000" might be the price of one tin or the total. A correct system asks for a review. Guessing a type without a review flag is a silent error.

## Deletion

Delete the audio within 30 days of the go/no-go report, as the consent text says.
