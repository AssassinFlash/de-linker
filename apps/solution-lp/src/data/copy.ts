import type { Lang } from "./systems.ts";
import type { SiteCopy } from "./copy/types.ts";
import { de } from "./copy/de.ts";
import { en } from "./copy/en.ts";
export type { SiteCopy, ScenarioScene, BrandLensItem } from "./copy/types.ts";

export const COPY: Record<Lang, SiteCopy> = { de, en };
