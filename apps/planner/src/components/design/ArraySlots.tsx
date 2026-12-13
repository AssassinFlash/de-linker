import { useState } from "react";
import type { PanelArray } from "../../domain/geometry.ts";
import type { GeometryCommand } from "../../domain/geometryCommands.ts";
import { __, sprintf } from "../../i18n.ts";

import type { PanelPose } from "../../domain/geometry.ts";
export function ArraySlots({
	array,
	poses,
	choose,
	edit,
}: {
	array: PanelArray;
	poses: readonly PanelPose[];
	choose: (id: string) => void;
	edit: (command: GeometryCommand) => boolean;
}) {
	const [page, setPage] = useState(0);
	const slotPoses = array
		? poses.filter((pose) => pose.array_id === array.id)
		: [];
	// Table pagination is an interface resource policy, not a calculation limit.
	const pageSize = 40,
		totalPages = Math.max(1, Math.ceil(slotPoses.length / pageSize)),
		currentPage = Math.min(page, totalPages - 1);
	return (
		<details className="sc-disclosure sc-module-table">
			<summary>
				{sprintf(__("Module slots in %s", "linker-tools"), array.name)}
			</summary>
			<div className="sc-table-scroll">
				<table className="sc-data-table">
					<thead>
						<tr>
							<th>{__("Row / column", "linker-tools")}</th>
							<th>{__("Status", "linker-tools")}</th>
							<th>{__("Actions", "linker-tools")}</th>
						</tr>
					</thead>
					<tbody>
						{slotPoses
							.slice(currentPage * pageSize, (currentPage + 1) * pageSize)
							.map((pose) => (
								<tr key={pose.id}>
									<td>
										{pose.row + 1} / {pose.column + 1}
									</td>
									<td>
										{pose.included
											? __("Included", "linker-tools")
											: __("Excluded", "linker-tools")}
									</td>
									<td>
										<button
											type="button"
											className="sc-text-button"
											onClick={() => choose(pose.id)}
										>
											{__("Select module", "linker-tools")}
										</button>
										<button
											type="button"
											className="sc-text-button"
											onClick={() =>
												edit({
													type: "toggle_panel",
													array_id: pose.array_id,
													row: pose.row,
													column: pose.column,
												})
											}
										>
											{pose.included
												? __("Exclude module", "linker-tools")
												: __("Restore module", "linker-tools")}
										</button>
									</td>
								</tr>
							))}
					</tbody>
				</table>
			</div>
			<div className="sc-actions">
				<button
					type="button"
					className="sc-text-button"
					disabled={currentPage === 0}
					onClick={() => setPage(currentPage - 1)}
				>
					{__("Previous", "linker-tools")}
				</button>
				<span>
					{sprintf(
						__("Page %1$d of %2$d", "linker-tools"),
						currentPage + 1,
						totalPages,
					)}
				</span>
				<button
					type="button"
					className="sc-text-button"
					disabled={currentPage + 1 >= totalPages}
					onClick={() => setPage(currentPage + 1)}
				>
					{__("Next", "linker-tools")}
				</button>
			</div>
		</details>
	);
}
