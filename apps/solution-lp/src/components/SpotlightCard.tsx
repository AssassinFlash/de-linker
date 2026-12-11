import React from "react";
import { motion, useMotionTemplate, useMotionValue } from "framer-motion";

interface SpotlightCardProps {
	children: React.ReactNode;
	className?: string;
	dark?: boolean;
	delay?: number;
}

export const SpotlightCard: React.FC<SpotlightCardProps> = ({
	children,
	className = "",
	dark = true,
	delay = 0,
}) => {
	const mouseX = useMotionValue(-300);
	const mouseY = useMotionValue(-300);

	function handleMouseMove(e: React.MouseEvent<HTMLDivElement>) {
		const rect = e.currentTarget.getBoundingClientRect();
		mouseX.set(e.clientX - rect.left);
		mouseY.set(e.clientY - rect.top);
	}

	const glowColor = dark
		? "rgba(52, 211, 153, 0.13)"
		: "rgba(16, 124, 82, 0.08)";
	const spotlightBg = useMotionTemplate`radial-gradient(380px circle at ${mouseX}px ${mouseY}px, ${glowColor}, transparent 80%)`;

	return (
		<motion.div
			initial={{ opacity: 0, y: 18 }}
			whileInView={{ opacity: 1, y: 0 }}
			viewport={{ once: true, margin: "-40px" }}
			transition={{ duration: 0.48, delay, ease: [0.22, 1, 0.36, 1] }}
			onMouseMove={handleMouseMove}
			className={`group relative overflow-hidden ${className}`}
		>
			<motion.div
				className="pointer-events-none absolute -inset-px opacity-0 transition-opacity duration-300 group-hover:opacity-100"
				style={{ background: spotlightBg }}
			/>
			<div className="relative z-10 h-full">{children}</div>
		</motion.div>
	);
};
