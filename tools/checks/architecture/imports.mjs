// Parse source text only. Never load the candidate's modules or tsconfig.
import { readFileSync } from 'node:fs';
import ts from 'typescript';

function imports(path, text) {
	const file = ts.createSourceFile(path, text, ts.ScriptTarget.Latest);
	if (file.parseDiagnostics.length) {
		const error = file.parseDiagnostics[0];
		throw new Error(path + ': ' + ts.flattenDiagnosticMessageText(error.messageText, '\n'));
	}
	const names = new Set();
	function add(specifier) {
		if (specifier && ts.isStringLiteralLike(specifier)) names.add(specifier.text);
	}
	function visit(node) {
		if (ts.isImportDeclaration(node) || ts.isExportDeclaration(node)) {
			const clause = node.importClause ?? node;
			const elements = clause.namedBindings?.elements ?? node.exportClause?.elements;
			const typesOnly = !clause.name && elements?.length && elements.every(item => item.isTypeOnly);
			if (!clause.isTypeOnly && !typesOnly) add(node.moduleSpecifier);
		} else if (ts.isCallExpression(node)) {
			const callee = node.expression;
			if (callee.kind === ts.SyntaxKind.ImportKeyword ||
				(ts.isIdentifier(callee) && callee.text === 'require')) add(node.arguments[0]);
		} else if (ts.isImportEqualsDeclaration(node) && !node.isTypeOnly) {
			add(node.moduleReference.expression);
		}
		ts.forEachChild(node, visit);
	}
	visit(file);
	return [...names];
}

const files = JSON.parse(readFileSync(0, 'utf8'));
for (const [path, text] of Object.entries(files)) files[path] = imports(path, text);
process.stdout.write(JSON.stringify(files));
