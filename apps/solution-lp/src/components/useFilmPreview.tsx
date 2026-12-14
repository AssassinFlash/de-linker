import { useEffect, useRef, useState } from "react";
import type { SiteCopy } from "../data/copy";
import { lpAsset } from "../landing";

interface Preview {
	film: SiteCopy["cinema"]["videos"][number];
	openFilm: () => void;
	openImage: (path: string, title: string) => void;
	className: string;
	onProgress?: (percent: number) => void;
}

export function useFilmPreview({
	film,
	openFilm,
	openImage,
	className,
	onProgress,
}: Preview) {
	const [unavailable, setUnavailable] = useState<string>();
	const player = useRef<HTMLVideoElement>(null);
	const failed = unavailable === film.src;
	useEffect(() => {
		const video = player.current;
		if (!video) return;
		video.muted = true;
		const sync = (visible: boolean) => {
			if (!visible) {
				video.pause();
				return;
			}
			void video.play().catch((error: unknown) => {
				// Scrolling away can interrupt play. Autoplay policy can also
				// require a gesture, in which case the full player still works.
				if (error instanceof DOMException && error.name === "NotSupportedError")
					setUnavailable(film.src);
			});
		};
		if (!("IntersectionObserver" in window)) {
			sync(true);
			return () => video.pause();
		}
		const observer = new IntersectionObserver((entries) =>
			sync(entries[entries.length - 1].isIntersecting),
		);
		observer.observe(video);
		return () => {
			observer.disconnect();
			video.pause();
		};
	}, [film.src, failed]);
	const preview = failed ? (
		<img className={className} src={lpAsset(film.poster)} alt={film.label} />
	) : (
		<video
			key={film.src}
			ref={player}
			muted
			loop
			playsInline
			preload="none"
			className={className}
			src={lpAsset(film.src)}
			poster={lpAsset(film.poster)}
			onError={() => setUnavailable(film.src)}
			onTimeUpdate={
				onProgress &&
				((e) => {
					const video = e.currentTarget;
					if (video.duration > 0)
						onProgress((video.currentTime / video.duration) * 100);
				})
			}
		/>
	);
	return {
		preview,
		failed,
		expand: failed ? () => openImage(film.poster, film.label) : openFilm,
	};
}
