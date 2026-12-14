import { lpAsset } from "../landing";

export function BrandMark({ className }: { className: string }) {
	return (
		<picture className="inline-flex shrink-0 items-center">
			<source
				type="image/webp"
				srcSet={lpAsset("assets/linker-logo-wordmark.webp")}
				width={248}
				height={94}
			/>
			<img
				src={lpAsset("assets/linker-logo-light.png")}
				alt="Linker"
				width={1680}
				height={792}
				className={className}
			/>
		</picture>
	);
}
