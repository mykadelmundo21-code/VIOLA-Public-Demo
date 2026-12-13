function toLocalDateTimeInputValue(date: Date): string {
  const localDate = new Date(
    date.getTime() - date.getTimezoneOffset() * 60_000,
  );

  return localDate.toISOString().slice(0, 16);
}

export function getLocalDateTimeInputLimits(): { min: string; max: string } {
  const now = new Date();
  now.setSeconds(0, 0);

  const earliest = new Date(now);
  earliest.setDate(earliest.getDate() - 7);

  return {
    min: toLocalDateTimeInputValue(earliest),
    max: toLocalDateTimeInputValue(now),
  };
}
