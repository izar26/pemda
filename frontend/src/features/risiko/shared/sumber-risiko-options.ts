export interface SumberRisikoSelectOption {
  value: string
  label: string
}

/**
 * Merges active master options with a preserved inactive historical selection (when editing old rows).
 */
export function buildSumberRisikoOptions(
  activeOptions: readonly string[] | undefined,
  currentValue?: string | null
): SumberRisikoSelectOption[] {
  const seen = new Set<string>()
  const options: SumberRisikoSelectOption[] = []

  for (const raw of activeOptions || []) {
    const trimmed = raw.trim()
    if (!trimmed || seen.has(trimmed)) continue
    seen.add(trimmed)
    options.push({ value: trimmed, label: trimmed })
  }

  const current = currentValue?.trim()
  if (current && !seen.has(current)) {
    options.unshift({
      value: current,
      label: `${current} (Nonaktif)`,
    })
  }

  return options
}
