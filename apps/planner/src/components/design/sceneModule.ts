import type SceneViewport from "./SceneViewport.tsx";
import { retryableModule } from "../../data/retryableModule.ts";

export const loadSceneModule = retryableModule<{
	default: typeof SceneViewport;
}>(() => import("./SceneViewport.tsx"));
