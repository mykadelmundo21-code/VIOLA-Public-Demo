export const INCIDENT_NARRATIVE_ERROR =
  "Please enter a clear incident statement . Random or incomplete text cannot be enhanced or submitted.";

export function isCoherentIncidentNarrative(value: string): boolean {
  const words = value.match(/\p{L}+/gu) ?? [];
  const letterCount = words.reduce((total, word) => total + [...word].length, 0);
  let vowelWordCount = 0;

  for (const word of words) {
    const hasVowel = /[aeiouyáéíóúàèìòùü]/iu.test(word);
    const isUppercaseAcronym = /^[A-Z]{2,}$/u.test(word);

    if (hasVowel) {
      vowelWordCount += 1;
    } else if ([...word].length > 2 && !isUppercaseAcronym) {
      return false;
    }
  }

  return words.length >= 3 && letterCount >= 8 && vowelWordCount >= 2;
}
