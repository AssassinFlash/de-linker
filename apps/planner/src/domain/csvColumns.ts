/** Suggest only names from a complete first record. Import validates the original bytes. */
export async function csvColumns(
	file: File,
	delimiter: string,
): Promise<string[] | null> {
	if (![",", ";", "\t"].includes(delimiter)) return null;
	// A long or ambiguous header keeps the manual mapping path.
	let text: string;
	try {
		text = await file.slice(0, 16384).text();
	} catch {
		return null;
	}
	const names: string[] = [];
	let value = "";
	let quoted = false;
	let closed = false;
	for (let i = 0; i < text.length; i++) {
		const c = text[i];
		if (c === "\uFFFD" || c === "\0") return null;
		if (quoted) {
			if (c !== '"') value += c;
			else if (text[i + 1] === '"') {
				value += '"';
				i++;
			} else {
				quoted = false;
				closed = true;
			}
		} else if (c === delimiter || c === "\n" || c === "\r") {
			if (!value.trim() || names.includes(value)) return null;
			names.push(value);
			if (c !== delimiter) return names.length >= 2 ? names : null;
			value = "";
			closed = false;
		} else if (closed) return null;
		else if (c === '"' && !value) quoted = true;
		else value += c;
	}
	return null;
}
