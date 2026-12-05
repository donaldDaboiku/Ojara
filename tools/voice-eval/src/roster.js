export const CONDITIONS = ['quiet', 'shop', 'market'];
export const SPEAKER_COUNT = 5;

export function assignCondition(promptNumber, speakerNumber) {
  return CONDITIONS[(promptNumber + speakerNumber) % CONDITIONS.length];
}

export function buildRoster(prompts) {
  const rows = [];
  for (const prompt of prompts) {
    const promptNumber = Number(prompt.id.slice(1));
    for (let speaker = 1; speaker <= SPEAKER_COUNT; speaker += 1) {
      rows.push({
        clip_id: `${prompt.id}-S${speaker}`,
        prompt_id: prompt.id,
        speaker_id: `S${speaker}`,
        language: prompt.language,
        condition: assignCondition(promptNumber, speaker),
        reference_transcript: prompt.prompt,
        ground_truth: { ...prompt.ground_truth, ambiguous: prompt.ambiguous === true },
        status: 'unrecorded',
        audio_present: false,
      });
    }
  }
  return rows;
}
