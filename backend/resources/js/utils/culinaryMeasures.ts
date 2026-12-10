import type { UnitType } from '../types';

export interface MeasureUnitOption {
  value: string;
  label: string;
  shortLabel: string;
  singular: string;
  plural: string;
  bases: UnitType[];
}

export const MEASURE_UNITS: MeasureUnitOption[] = [
  { value: 'g', label: 'g (gramas)', shortLabel: 'g', singular: 'g', plural: 'g', bases: ['g'] },
  { value: 'kg', label: 'kg (quilo)', shortLabel: 'kg', singular: 'kg', plural: 'kg', bases: ['g'] },
  { value: 'ml', label: 'ml (mililitros)', shortLabel: 'ml', singular: 'ml', plural: 'ml', bases: ['ml'] },
  { value: 'l', label: 'L (litros)', shortLabel: 'L', singular: 'L', plural: 'L', bases: ['ml'] },
  { value: 'un', label: 'un (unidades)', shortLabel: 'un', singular: 'un', plural: 'un', bases: ['un', 'g'] },
  { value: 'xicara', label: 'Xícara', shortLabel: 'xíc.', singular: 'xícara', plural: 'xícaras', bases: ['g', 'ml'] },
  { value: 'colher_sopa', label: 'Col. sopa', shortLabel: 'col. sopa', singular: 'col. sopa', plural: 'col. sopa', bases: ['g', 'ml'] },
  { value: 'colher_sobremesa', label: 'Col. sobremesa', shortLabel: 'col. sobrem.', singular: 'col. sobremesa', plural: 'col. sobremesa', bases: ['g', 'ml'] },
  { value: 'colher_cha', label: 'Col. chá', shortLabel: 'col. chá', singular: 'col. chá', plural: 'col. chá', bases: ['g', 'ml'] },
  { value: 'copo_americano', label: 'Copo americano', shortLabel: 'copo amer.', singular: 'copo americano', plural: 'copos americanos', bases: ['g', 'ml'] },
  { value: 'lata', label: 'Lata', shortLabel: 'lata', singular: 'lata', plural: 'latas', bases: ['g', 'ml'] },
  { value: 'caixa', label: 'Caixa / Caixinha', shortLabel: 'cx', singular: 'caixa', plural: 'caixas', bases: ['g', 'ml'] },
  { value: 'pacote', label: 'Pacote', shortLabel: 'pct', singular: 'pacote', plural: 'pacotes', bases: ['g', 'ml'] },
  { value: 'tablete', label: 'Tablete', shortLabel: 'tab.', singular: 'tablete', plural: 'tabletes', bases: ['g'] },
  { value: 'pitada', label: 'Pitada', shortLabel: 'pitada', singular: 'pitada', plural: 'pitadas', bases: ['g'] },
];

export const UNIT_OPTIONS_BY_BASE: Record<UnitType, MeasureUnitOption[]> = {
  g: MEASURE_UNITS.filter((u) => u.bases.includes('g')),
  ml: MEASURE_UNITS.filter((u) => u.bases.includes('ml')),
  un: MEASURE_UNITS.filter((u) => u.bases.includes('un')),
};

interface DensityRule {
  keywords: string[];
  g?: Record<string, number>;
  ml?: Record<string, number>;
  un?: Record<string, number>;
  preferredContainer?: string;
}

const DENSITY_RULES: DensityRule[] = [
  {
    keywords: ['acucar de confeiteiro', 'glacucar', 'impalpavel'],
    g: { xicara: 140, colher_sopa: 10, colher_sobremesa: 7, colher_cha: 3, copo_americano: 110 },
  },
  {
    keywords: ['acucar mascavo', 'demerara'],
    g: { xicara: 160, colher_sopa: 13, colher_sobremesa: 9, colher_cha: 4, copo_americano: 130 },
  },
  {
    keywords: ['acucar'],
    g: { xicara: 180, colher_sopa: 15, colher_sobremesa: 10, colher_cha: 5, copo_americano: 145 },
  },
  {
    keywords: ['farinha', 'amido', 'maisena', 'maizena'],
    g: { xicara: 120, colher_sopa: 10, colher_sobremesa: 7, colher_cha: 3, copo_americano: 95 },
  },
  {
    keywords: ['cacau', 'chocolate em po', 'achocolatado', 'nescau', 'toddy'],
    g: { xicara: 100, colher_sopa: 8, colher_sobremesa: 6, colher_cha: 3, copo_americano: 80 },
  },
  {
    keywords: ['leite em po', 'ninho'],
    g: { xicara: 100, colher_sopa: 10, colher_sobremesa: 7, colher_cha: 3, copo_americano: 80, lata: 380, pacote: 400 },
  },
  {
    keywords: ['leite condensado'],
    g: { lata: 395, caixa: 395, xicara: 310, colher_sopa: 20, colher_sobremesa: 14, colher_cha: 7 },
    ml: { lata: 300, caixa: 300, xicara: 240, colher_sopa: 15, colher_cha: 5 },
    preferredContainer: 'lata',
  },
  {
    keywords: ['creme de leite'],
    g: { caixa: 200, lata: 300, xicara: 240, colher_sopa: 15, colher_sobremesa: 10, colher_cha: 5 },
    ml: { caixa: 200, lata: 300, xicara: 240, colher_sopa: 15, colher_cha: 5 },
    preferredContainer: 'caixa',
  },
  {
    keywords: ['manteiga', 'margarina'],
    g: { xicara: 200, colher_sopa: 15, colher_sobremesa: 10, colher_cha: 5, tablete: 200 },
  },
  {
    keywords: ['doce de leite', 'requeijao', 'cream cheese', 'nutella'],
    g: { xicara: 240, colher_sopa: 20, colher_sobremesa: 13, colher_cha: 7 },
  },
  {
    keywords: ['oleo', 'azeite'],
    g: { xicara: 200, colher_sopa: 14, colher_sobremesa: 9, colher_cha: 4.5, copo_americano: 160 },
    ml: { xicara: 220, colher_sopa: 15, colher_sobremesa: 10, colher_cha: 5, copo_americano: 175 },
  },
  {
    keywords: ['fermento biologico'],
    g: { pacote: 10, colher_sopa: 10, colher_sobremesa: 7, colher_cha: 3 },
    preferredContainer: 'pacote',
  },
  {
    keywords: ['fermento'],
    g: { colher_sopa: 12, colher_sobremesa: 8, colher_cha: 4, xicara: 140 },
  },
  {
    keywords: ['sal', 'bicarbonato'],
    g: { colher_sopa: 18, colher_sobremesa: 12, colher_cha: 5, pitada: 0.5 },
  },
  {
    keywords: ['coco ralado'],
    g: { xicara: 80, pacote: 100, colher_sopa: 7, colher_cha: 2.5 },
  },
  {
    keywords: ['aveia'],
    g: { xicara: 100, colher_sopa: 10, colher_cha: 3.5 },
  },
  {
    keywords: ['fuba', 'polvilho', 'tapioca'],
    g: { xicara: 150, colher_sopa: 12, colher_cha: 4, copo_americano: 120 },
  },
  {
    keywords: ['mel', 'glucose'],
    g: { xicara: 300, colher_sopa: 20, colher_cha: 7 },
    ml: { xicara: 240, colher_sopa: 15, colher_cha: 5 },
  },
  {
    keywords: ['ovo'],
    g: { un: 50 },
    un: { un: 1 },
  },
];

const FALLBACK_FACTORS: Record<UnitType, Record<string, number>> = {
  ml: {
    ml: 1,
    l: 1000,
    xicara: 240,
    copo_americano: 190,
    colher_sopa: 15,
    colher_sobremesa: 10,
    colher_cha: 5,
    lata: 350,
    caixa: 1000,
    pacote: 200,
  },
  g: {
    g: 1,
    kg: 1000,
    xicara: 150,
    copo_americano: 120,
    colher_sopa: 12,
    colher_sobremesa: 8,
    colher_cha: 4,
    lata: 395,
    caixa: 200,
    pacote: 100,
    tablete: 200,
    pitada: 0.5,
    un: 50,
  },
  un: {
    un: 1,
  },
};

function normalizeText(text: string): string {
  return text
    .trim()
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '');
}

function findDensityRule(ingredientName: string): DensityRule | undefined {
  const normalized = normalizeText(ingredientName);
  if (!normalized) return undefined;
  return DENSITY_RULES.find((rule) => rule.keywords.some((kw) => normalized.includes(kw)));
}

function resolveFactor(ingredientName: string, targetBase: UnitType, unit: string): number {
  const rule = findDensityRule(ingredientName);
  if (rule) {
    if (targetBase === 'g' && rule.g?.[unit]) return rule.g[unit];
    if (targetBase === 'ml' && rule.ml?.[unit]) return rule.ml[unit];
    if (targetBase === 'un' && rule.un?.[unit]) return rule.un[unit];
    if (targetBase === 'ml' && rule.g?.[unit]) return rule.g[unit];
    if (targetBase === 'g' && rule.ml?.[unit]) return rule.ml[unit];
  }
  return FALLBACK_FACTORS[targetBase]?.[unit] ?? 1;
}

export function convertToBaseUnit(
  quantity: number,
  measureUnit: string,
  ingredientName: string,
  targetBase: UnitType
): { baseQuantity: number; baseUnit: UnitType; isApproximate: boolean } {
  if (!quantity || quantity <= 0) {
    return { baseQuantity: 0, baseUnit: targetBase, isApproximate: false };
  }

  if (measureUnit === targetBase) {
    return { baseQuantity: quantity, baseUnit: targetBase, isApproximate: false };
  }

  if (targetBase === 'g' && measureUnit === 'kg') {
    return { baseQuantity: Math.round(quantity * 1000 * 10000) / 10000, baseUnit: 'g', isApproximate: false };
  }

  if (targetBase === 'ml' && measureUnit === 'l') {
    return { baseQuantity: Math.round(quantity * 1000 * 10000) / 10000, baseUnit: 'ml', isApproximate: false };
  }

  const factor = resolveFactor(ingredientName, targetBase, measureUnit);
  return {
    baseQuantity: Math.round(quantity * factor * 10000) / 10000,
    baseUnit: targetBase,
    isApproximate: true,
  };
}

function formatNumberPt(value: number): string {
  const rounded = Math.round(value * 100) / 100;
  return rounded.toLocaleString('pt-BR', { maximumFractionDigits: 2 });
}

function formatFraction(value: number): string {
  const whole = Math.floor(value + 0.001);
  const frac = value - whole;

  let fracStr: string | null = null;
  if (Math.abs(frac - 0.25) < 0.04) fracStr = '1/4';
  else if (Math.abs(frac - 0.33) < 0.05) fracStr = '1/3';
  else if (Math.abs(frac - 0.5) < 0.04) fracStr = '1/2';
  else if (Math.abs(frac - 0.67) < 0.05) fracStr = '2/3';
  else if (Math.abs(frac - 0.75) < 0.04) fracStr = '3/4';

  if (fracStr) {
    return whole > 0 ? `${whole} e ${fracStr}` : fracStr;
  }
  if (Math.abs(frac) < 0.05) {
    return String(Math.max(1, whole));
  }
  return formatNumberPt(value);
}

function roundToFriendlyFraction(value: number): number {
  if (value <= 0) return 0;
  const whole = Math.floor(value);
  const frac = value - whole;
  const candidates = [0, 0.25, 0.33, 0.5, 0.67, 0.75, 1];
  let best = 0;
  let minDiff = 999;
  for (const cand of candidates) {
    const diff = Math.abs(frac - cand);
    if (diff < minDiff) {
      minDiff = diff;
      best = cand;
    }
  }
  const result = whole + best;
  return result > 0 ? result : 0.25;
}

export function formatUnitLabel(unit: string, quantity: number): string {
  const meta = MEASURE_UNITS.find((u) => u.value === unit);
  if (!meta) return unit;
  return quantity > 1.05 ? meta.plural : meta.singular;
}

export function formatBaseDisplay(baseQuantity: number, baseUnit: UnitType): string {
  if (baseUnit === 'g' && baseQuantity >= 1000) {
    return `${formatNumberPt(baseQuantity / 1000)} kg`;
  }
  if (baseUnit === 'ml' && baseQuantity >= 1000) {
    return `${formatNumberPt(baseQuantity / 1000)} L`;
  }
  return `${formatNumberPt(baseQuantity)} ${baseUnit}`;
}

export function formatHouseholdEquivalent(
  baseQuantity: number,
  baseUnit: UnitType,
  ingredientName: string
): string | null {
  if (baseQuantity <= 0 || baseUnit === 'un') return null;

  const rule = findDensityRule(ingredientName);
  if (rule?.preferredContainer) {
    const containerFactor = resolveFactor(ingredientName, baseUnit, rule.preferredContainer);
    if (containerFactor > 0 && baseQuantity >= containerFactor * 0.45) {
      const qty = roundToFriendlyFraction(baseQuantity / containerFactor);
      return `≈ ${formatFraction(qty)} ${formatUnitLabel(rule.preferredContainer, qty)}`;
    }
  }

  const xicaraFactor = resolveFactor(ingredientName, baseUnit, 'xicara');
  if (xicaraFactor > 0 && baseQuantity >= xicaraFactor * 0.24) {
    const qty = roundToFriendlyFraction(baseQuantity / xicaraFactor);
    return `≈ ${formatFraction(qty)} ${formatUnitLabel('xicara', qty)}`;
  }

  const colSopaFactor = resolveFactor(ingredientName, baseUnit, 'colher_sopa');
  if (colSopaFactor > 0 && baseQuantity >= colSopaFactor * 0.5) {
    const qty = roundToFriendlyFraction(baseQuantity / colSopaFactor);
    return `≈ ${formatFraction(qty)} ${formatUnitLabel('colher_sopa', qty)}`;
  }

  const colChaFactor = resolveFactor(ingredientName, baseUnit, 'colher_cha');
  if (colChaFactor > 0 && baseQuantity >= colChaFactor * 0.25) {
    const qty = roundToFriendlyFraction(baseQuantity / colChaFactor);
    return `≈ ${formatFraction(qty)} ${formatUnitLabel('colher_cha', qty)}`;
  }

  if (baseUnit === 'g') {
    const qty = Math.max(1, Math.round(baseQuantity / 0.5));
    return `≈ ${qty} ${formatUnitLabel('pitada', qty)}`;
  }

  return null;
}

export function scaleDisplayMeasure(
  baseQuantity: number,
  baseUnit: UnitType,
  ingredientName: string,
  displayQuantity?: number | null,
  displayUnit?: string | null,
  multiplier = 1
): { baseDisplay: string; householdDisplay: string | null; dualDisplay: string } {
  const scaledBase = baseQuantity * multiplier;
  const baseDisplay = formatBaseDisplay(scaledBase, baseUnit);

  let householdDisplay: string | null = null;
  if (displayQuantity && displayQuantity > 0 && displayUnit && displayUnit !== baseUnit) {
    const scaledDisplay = displayQuantity * multiplier;
    householdDisplay = `${formatFraction(scaledDisplay)} ${formatUnitLabel(displayUnit, scaledDisplay)}`;
  } else {
    householdDisplay = formatHouseholdEquivalent(scaledBase, baseUnit, ingredientName);
  }

  const dualDisplay = householdDisplay ? `${baseDisplay} (${householdDisplay})` : baseDisplay;
  return { baseDisplay, householdDisplay, dualDisplay };
}
