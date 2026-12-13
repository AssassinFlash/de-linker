import type { Vec2 } from "../../domain/geometry.ts";
const MEDIA = ["image/png", "image/jpeg", "image/webp"] as const;
type MediaType = (typeof MEDIA)[number];
// Initial browser intake policy for the drawing image; not a roof limit.
const MAX_IMAGE_BYTES = 8 * 1024 * 1024;

export interface Drawing {
	url: string;
	media_type: MediaType;
	pixel_width: number;
	pixel_height: number;
	name: string;
	size: number;
}

/** The image's own pixels, read from the decoded file rather than typed. */
export async function decodeImage(file: File): Promise<Drawing> {
	if (
		file.size > MAX_IMAGE_BYTES ||
		!(MEDIA as readonly string[]).includes(file.type)
	)
		throw new Error("image_calibration_file");
	const bitmap = await createImageBitmap(file);
	try {
		const width = bitmap.width,
			height = bitmap.height;
		if (
			!Number.isSafeInteger(width) ||
			!Number.isSafeInteger(height) ||
			width <= 0 ||
			height <= 0
		)
			throw new Error("image_calibration_file");
		return {
			url: URL.createObjectURL(file),
			media_type: file.type as MediaType,
			pixel_width: width,
			pixel_height: height,
			name: file.name,
			size: file.size,
		};
	} finally {
		bitmap.close();
	}
}

/**
 * A click on the `xMidYMid meet` SVG surface as an image pixel. The viewBox is
 * the image's own pixel grid, so the letterboxing must be removed before the
 * point can name a pixel; an off-image click names nothing.
 */
export function imagePixel(
	box: { width: number; height: number },
	clientX: number,
	clientY: number,
	width: number,
	height: number,
	left = 0,
	top = 0,
): Vec2 | null {
	if (box.width <= 0 || box.height <= 0 || width <= 0 || height <= 0)
		return null;
	const scale = Math.min(box.width / width, box.height / height);
	if (!(scale > 0) || !Number.isFinite(scale)) return null;
	const drawnWidth = width * scale,
		drawnHeight = height * scale,
		x = (clientX - left - (box.width - drawnWidth) / 2) / scale,
		y = (clientY - top - (box.height - drawnHeight) / 2) / scale;
	if (!Number.isFinite(x) || !Number.isFinite(y)) return null;
	if (x < 0 || y < 0 || x > width || y > height) return null;
	return [x, y];
}
