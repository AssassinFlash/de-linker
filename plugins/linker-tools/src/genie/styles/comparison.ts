export const comparison = /* css */ `
.g-cmp-wrap {
	container: comparison / inline-size;
	min-width: 0;
	border: 1px solid #d9e5df;
	border-radius: 16px;
	background: #fff;
}
.g-cmp-tbl {
	width: 100%;
	table-layout: fixed;
	border-spacing: 0;
	font-size: 13px;
	color: #263d36;
	line-height: 1.5;
	font-variant-numeric: tabular-nums;
}
.g-cmp-cap {
	padding: 16px;
	text-align: left;
	color: #103b32;
	font-size: 15px;
	font-weight: 700;
}
.g-cmp-tbl :is(th, td) {
	padding: 13px 12px;
	border-top: 1px solid #dce7e1;
	overflow-wrap: anywhere;
}
.g-cmp-tbl th {
	color: #143b33;
	text-align: left;
	font-weight: 600;
}
.g-cmp-tbl thead th {
	background: #edf7f3;
	padding-block: 6px;
}
.g-cmp-tbl thead th:first-child {
	width: 29%;
	padding-left: 16px;
}
.g-cmp-tbl .g-link {
	justify-content: center;
	text-wrap: balance;
	text-decoration-thickness: 1px;
	text-underline-offset: 3px;
}
.g-cmp-tbl tbody th {
	padding-left: 16px;
}
.g-cmp-tbl td,
.g-cmp-tbl th:not(:first-child) {
	text-align: center;
}
.g-cmp-tbl :is(td, th) + :is(td, th) {
	border-left: 1px solid #e4ece8;
}
@media (min-height: 520px) {
	.g-cmp-tbl thead {
		position: sticky;
		top: 0;
		z-index: 1;
	}
}

/* The label belongs to the whole group. Give each model the same share
   of the width in a dock, on a phone or beside the history panel. */
@container comparison (max-width: 660px) {
	.g-cmp-tbl, .g-cmp-cap, .g-cmp-tbl thead, .g-cmp-tbl tbody {
		display: block;
	}
	.g-cmp-tbl tr {
		display: grid;
		grid-template-columns: repeat(var(--model-count), minmax(0, 1fr));
	}
	.g-cmp-tbl thead th:first-child {
		display: none;
	}
	.g-cmp-tbl thead th {
		display: flex;
		align-items: center;
		justify-content: center;
		line-height: 1.4;
		padding: 8px 5px;
		font-size: 12px;
	}
	.g-cmp-tbl tbody th {
		grid-column: 1/-1;
		background: #f7f9f8;
		padding: 10px 12px;
		text-align: center;
	}
	.g-cmp-tbl td {
		padding: 12px 4px;
		font-weight: 550;
	}
	.g-cmp-tbl tr > :nth-child(2) {
		border-left: 0;
	}
	.g-cmp-tbl tbody tr:last-child td:nth-child(2) {
		border-bottom-left-radius: 16px;
	}
}
/* Four long names cannot fit on one line of columns in a phone or a dock. */
@container comparison (max-width: 420px) {
	.g-cmp-tbl:has(thead th:nth-child(5)) {
		thead {
			position: static;
		}
		tr {
			grid-template-columns: repeat(2, minmax(0, 1fr));
		}
		tr > :nth-child(4) {
			border-left: 0;
		}
		td {
			display: grid;
			grid-template-rows: 1fr auto;
			gap: 6px;
			font-size: 14px;
			padding: 12px 8px;
		}
		td::before {
			content: attr(data-model);
			font-size: 12px;
			color: #48615b;
			line-height: 1.4;
			text-wrap: balance;
		}
	}
}
`;
