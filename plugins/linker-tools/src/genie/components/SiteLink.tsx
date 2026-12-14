import type { ReactNode } from 'react';
import { siteLink } from '../transport';

export function SiteLink( {
	href,
	children,
	className = 'g-link',
}: {
	href?: string;
	children?: ReactNode;
	className?: string;
} ) {
	const url = siteLink( href );
	return url ? (
		<a
			href={ url }
			className={ className }
			target="_blank"
			rel="noopener noreferrer"
		>
			{ children }
		</a>
	) : (
		<span>{ children }</span>
	);
}
