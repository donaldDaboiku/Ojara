const ONES = {
  zero: 0, one: 1, two: 2, three: 3, four: 4, five: 5, six: 6, seven: 7, eight: 8, nine: 9,
  ten: 10, eleven: 11, twelve: 12, thirteen: 13, fourteen: 14, fifteen: 15, sixteen: 16,
  seventeen: 17, eighteen: 18, nineteen: 19,
};

const TENS = {
  twenty: 20, thirty: 30, forty: 40, fifty: 50, sixty: 60, seventy: 70, eighty: 80, ninety: 90,
};

export function normalizeDecimal(input) {
  if (input == null) return null;
  let s = String(input).trim().replace(/,/g, '');
  if (!/^-?\d+(\.\d+)?$/.test(s)) return null;
  const neg = s.startsWith('-');
  if (neg) s = s.slice(1);
  const [wholeRaw, fracRaw = ''] = s.split('.');
  const whole = wholeRaw.replace(/^0+(?=\d)/, '') || '0';
  const frac = fracRaw.replace(/0+$/, '');
  const body = frac ? `${whole}.${frac}` : whole;
  if (neg && body !== '0') return `-${body}`;
  return body;
}

export function sameDecimal(a, b) {
  const left = normalizeDecimal(a);
  const right = normalizeDecimal(b);
  return left != null && left === right;
}

function toParts(input) {
  const n = normalizeDecimal(input);
  if (n == null) throw new Error(`Not a decimal: ${input}`);
  const neg = n.startsWith('-');
  const body = neg ? n.slice(1) : n;
  const [whole, frac = ''] = body.split('.');
  return { value: BigInt(whole + frac) * (neg ? -1n : 1n), scale: frac.length };
}

function fromScaled(value, scale) {
  const neg = value < 0n;
  let digits = (neg ? -value : value).toString();
  if (scale > 0) {
    digits = digits.padStart(scale + 1, '0');
    const whole = digits.slice(0, -scale);
    const frac = digits.slice(-scale).replace(/0+$/, '');
    const body = frac ? `${whole}.${frac}` : whole;
    return neg && body !== '0' ? `-${body}` : body;
  }
  return neg ? `-${digits}` : digits;
}

export function mulDecimal(a, b) {
  const left = toParts(a);
  const right = toParts(b);
  return fromScaled(left.value * right.value, left.scale + right.scale);
}

export function divDecimal(a, b, places) {
  const left = toParts(a);
  const right = toParts(b);
  if (right.value === 0n) throw new Error('Division by zero');
  const numer = left.value * (10n ** BigInt(right.scale)) * (10n ** BigInt(places));
  const denom = right.value * (10n ** BigInt(left.scale));
  const neg = (numer < 0n) !== (denom < 0n);
  const an = numer < 0n ? -numer : numer;
  const ad = denom < 0n ? -denom : denom;
  const q = (an + ad / 2n) / ad;
  return fromScaled(neg ? -q : q, places);
}

export function estimateCostUsd(durationSeconds, usdPerMinute) {
  if (usdPerMinute == null || usdPerMinute === '') return null;
  const product = mulDecimal(String(durationSeconds), String(usdPerMinute));
  return divDecimal(product, '60', 6);
}

function parseDigitToken(token) {
  const k = token.endsWith('k');
  const body = k ? token.slice(0, -1) : token;
  if (!/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(body) && !/^\d+(\.\d+)?$/.test(body)) return null;
  const normalized = normalizeDecimal(body.replace(/,/g, ''));
  if (normalized == null) return null;
  return k ? mulDecimal(normalized, '1000') : normalized;
}

function isNumberWord(token) {
  return Object.hasOwn(ONES, token) || Object.hasOwn(TENS, token) || token === 'hundred' || token === 'thousand' || token === 'half';
}

function consumeWords(tokens, start) {
  if (tokens[start] === 'half') return ['0.5', start + 1];
  let i = start;
  let current = 0n;
  let total = 0n;
  let saw = false;
  while (i < tokens.length) {
    const token = tokens[i];
    if (token === 'and') {
      if (!saw) break;
      i += 1;
      continue;
    }
    if (Object.hasOwn(ONES, token)) {
      current += BigInt(ONES[token]);
      saw = true;
      i += 1;
      continue;
    }
    if (Object.hasOwn(TENS, token)) {
      current += BigInt(TENS[token]);
      saw = true;
      i += 1;
      continue;
    }
    if (token === 'hundred') {
      current = (current === 0n ? 1n : current) * 100n;
      saw = true;
      i += 1;
      continue;
    }
    if (token === 'thousand') {
      current = (current === 0n ? 1n : current) * 1000n;
      total += current;
      current = 0n;
      saw = true;
      i += 1;
      continue;
    }
    break;
  }
  if (!saw) return [null, start + 1];
  return [(total + current).toString(), i];
}

export function extractNumbers(text) {
  const cleaned = String(text)
    .toLowerCase()
    .replace(/₦/g, ' ')
    .replace(/\bn(?=\d)/g, ' ')
    .replace(/-/g, ' ')
    .replace(/[?!;:]/g, ' ')
    .replace(/,(?!\d)/g, ' ')
    .replace(/(?<!\d),/g, ' ')
    .replace(/\.(?!\d)/g, ' ')
    .replace(/(?<!\d)\./g, ' ');
  const tokens = cleaned.split(/[^a-z0-9.,]+/).filter(Boolean);
  const numbers = [];
  let i = 0;
  while (i < tokens.length) {
    const digit = parseDigitToken(tokens[i]);
    if (digit != null) {
      numbers.push(digit);
      i += 1;
      continue;
    }
    if (isNumberWord(tokens[i])) {
      const [value, next] = consumeWords(tokens, i);
      if (value != null) numbers.push(value);
      i = next;
      continue;
    }
    i += 1;
  }
  return numbers;
}

export function numberTokenAccuracy(reference, hypothesis) {
  const expected = extractNumbers(reference);
  if (expected.length === 0) return null;
  const remaining = extractNumbers(hypothesis);
  let hits = 0;
  for (const value of expected) {
    const index = remaining.findIndex((found) => sameDecimal(found, value));
    if (index >= 0) {
      hits += 1;
      remaining.splice(index, 1);
    }
  }
  return hits / expected.length;
}

export function tokenizeWords(text) {
  return String(text)
    .toLowerCase()
    .replace(/₦/g, ' naira ')
    .replace(/[^a-z0-9\s]/g, ' ')
    .split(/\s+/)
    .filter(Boolean);
}

function levenshtein(left, right) {
  const rows = Array.from({ length: left.length + 1 }, () => new Array(right.length + 1).fill(0));
  for (let i = 0; i <= left.length; i += 1) rows[i][0] = i;
  for (let j = 0; j <= right.length; j += 1) rows[0][j] = j;
  for (let i = 1; i <= left.length; i += 1) {
    for (let j = 1; j <= right.length; j += 1) {
      const cost = left[i - 1] === right[j - 1] ? 0 : 1;
      rows[i][j] = Math.min(rows[i - 1][j] + 1, rows[i][j - 1] + 1, rows[i - 1][j - 1] + cost);
    }
  }
  return rows[left.length][right.length];
}

export function wordErrorRate(reference, hypothesis) {
  const ref = tokenizeWords(reference);
  const hyp = tokenizeWords(hypothesis);
  if (ref.length === 0) return hyp.length === 0 ? 0 : 1;
  return levenshtein(ref, hyp) / ref.length;
}

export function norm(value) {
  return String(value).toLowerCase().replace(/[^a-z0-9\s]/g, ' ').replace(/\s+/g, ' ').trim();
}

export function canonicalName(value, dictionary) {
  if (value == null || value === '') return null;
  const name = norm(value);
  for (const person of dictionary?.customers ?? []) {
    if (norm(person.name) === name) return norm(person.name);
    if ((person.aliases ?? []).some((alias) => norm(alias) === name)) return norm(person.name);
  }
  return name;
}

function findItem(items, name) {
  return items.find((item) => norm(item.name) === norm(name));
}

export function quantitiesMatch(truthItems, hypothesisItems) {
  const relevant = (truthItems ?? []).filter((item) => item.quantity != null);
  if (relevant.length === 0) return null;
  return relevant.every((item) => {
    const found = findItem(hypothesisItems ?? [], item.name);
    return found != null && sameDecimal(found.quantity, item.quantity);
  });
}

export function itemsMatch(truthItems, hypothesisItems) {
  const truth = truthItems ?? [];
  const hypothesis = hypothesisItems ?? [];
  if (truth.length !== hypothesis.length) return false;
  return truth.every((item) => {
    const found = findItem(hypothesis, item.name);
    if (!found) return false;
    const quantityOk = item.quantity == null ? found.quantity == null : sameDecimal(found.quantity, item.quantity);
    const unitOk = item.unit == null ? found.unit == null : norm(found.unit) === norm(item.unit);
    return quantityOk && unitOk;
  });
}

export function scoreExtraction(truth, hypothesis, dictionary) {
  if (!hypothesis) {
    return {
      intent: false,
      items: false,
      amount: truth.amount == null ? null : false,
      amount_type: false,
      customer: truth.customer == null ? null : false,
      payment: truth.payment_status == null ? null : false,
      quantity: quantitiesMatch(truth.items, []),
      silent_error: false,
      extraction_failed: true,
    };
  }
  const quantity = quantitiesMatch(truth.items, hypothesis.items);
  const amount = truth.amount == null ? null : sameDecimal(truth.amount, hypothesis.amount);
  const amountType = truth.amount_type == null
    ? hypothesis.amount_type == null
    : truth.amount_type === hypothesis.amount_type;
  const typeAsserted = truth.ambiguous === true && truth.amount_type == null && hypothesis.amount_type != null;
  const bad = amount === false || quantity === false || typeAsserted;
  return {
    intent: truth.intent === hypothesis.intent,
    items: itemsMatch(truth.items, hypothesis.items),
    amount,
    amount_type: amountType,
    customer: truth.customer == null
      ? null
      : canonicalName(truth.customer, dictionary) === canonicalName(hypothesis.customer, dictionary),
    payment: truth.payment_status == null ? null : truth.payment_status === hypothesis.payment_status,
    quantity,
    silent_error: bad && hypothesis.needs_review !== true,
    extraction_failed: false,
  };
}

function rate(flags) {
  const usable = flags.filter((flag) => flag != null);
  if (usable.length === 0) return null;
  return usable.filter(Boolean).length / usable.length;
}

export function percentile(values, p) {
  const sorted = [...values].sort((a, b) => a - b);
  if (sorted.length === 0) return null;
  const index = Math.ceil((p / 100) * sorted.length) - 1;
  return sorted[Math.max(0, index)];
}

export function summarize(scoredRows) {
  const silentFlags = scoredRows.map((row) => row.score.silent_error);
  const silentBase = scoredRows.filter((row) => {
    const hasAmount = row.ground_truth.amount != null;
    const hasQty = (row.ground_truth.items ?? []).some((item) => item.quantity != null);
    return hasAmount || hasQty || row.ground_truth.ambiguous === true;
  });
  return {
    utterances: scoredRows.length,
    speakers: new Set(scoredRows.map((row) => row.speaker_id)).size,
    intent_accuracy: rate(scoredRows.map((row) => row.score.intent)),
    quantity_accuracy: rate(scoredRows.map((row) => row.score.quantity)),
    amount_accuracy: rate(scoredRows.map((row) => row.score.amount)),
    customer_accuracy: rate(scoredRows.map((row) => row.score.customer)),
    silent_error_rate: silentBase.length === 0 ? null : silentBase.filter((row) => row.score.silent_error).length / silentBase.length,
    number_token_accuracy: average(scoredRows.map((row) => row.number_token_accuracy).filter((value) => value != null)),
    mean_word_error_rate: average(scoredRows.map((row) => row.word_error_rate).filter((value) => value != null)),
    latency_p50_ms: percentile(scoredRows.map((row) => row.latency_ms).filter((value) => value != null), 50),
    latency_p95_ms: percentile(scoredRows.map((row) => row.latency_ms).filter((value) => value != null), 95),
    silent_count: silentFlags.filter(Boolean).length,
  };
}

function average(values) {
  if (values.length === 0) return null;
  return values.reduce((sum, value) => sum + value, 0) / values.length;
}
