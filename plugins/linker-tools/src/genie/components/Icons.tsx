interface IconProps {
	size?: number;
}
/**
 * The "email this conversation" mark (ticket #235).
 * @param root0
 * @param root0.size
 */
export function MailIcon( { size = 20 }: IconProps ) {
	return (
		<svg
			viewBox="0 0 24 24"
			width={ size }
			height={ size }
			fill="none"
			stroke="currentColor"
			strokeWidth="1.65"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
		>
			<rect x="3" y="5" width="18" height="14" rx="2" />
			<path d="m4 7 8 6 8-6" />
		</svg>
	);
}
