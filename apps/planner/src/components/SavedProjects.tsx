import {
	MAX_PROJECT_TITLE_LENGTH,
	projectTitleSearch,
} from "../data/projectIndex.ts";
import { __, sprintf } from "../i18n.ts";
import { Icon } from "./Icon.tsx";
import { Notice } from "./Notice.tsx";
import { replacePlannerLocation } from "../data/plannerLocation.ts";

import type { useSavedProjects } from "./useSavedProjects.ts";
export function SavedProjects({
	list,
	projectIndex,
	hidden,
	select,
	recheck,
	locale,
}: {
	list: ReturnType<typeof useSavedProjects>;
	projectIndex: boolean;
	hidden: boolean;
	select: (id: string) => void;
	recheck: () => void;
	locale: string;
}) {
	const {
		projects,
		index,
		titleQuery,
		setTitleQuery,
		confirm,
		cancel,
		confirmingDelete,
		deleteBusy,
		deleteFailure,
		remove,
	} = list;
	return (
		<section
			className="sc-card sc-saved-projects"
			hidden={hidden}
			aria-labelledby="sc-projects-heading"
		>
			<div className="sc-section-head">
				<h2 id="sc-projects-heading">{__("Saved projects", "linker-tools")}</h2>
				<button
					className="sc-button"
					aria-label={__("Refresh projects", "linker-tools")}
					disabled={index.isFetching}
					onClick={() => {
						void index.refetch();
					}}
				>
					<Icon name="refresh" />
				</button>
			</div>
			{projectIndex && (
				<form
					className="sc-actions sc-project-search"
					role="search"
					onSubmit={(event) => {
						event.preventDefault();
						const name = new FormData(event.currentTarget).get(
							"project_search",
						);
						const query = projectTitleSearch(
							typeof name === "string" ? name : null,
						);
						const url = new URL(location.href);
						if (query) url.searchParams.set("project_search", query);
						else url.searchParams.delete("project_search");
						replacePlannerLocation(url);
						setTitleQuery(query);
					}}
				>
					<label className="sc-field">
						{__("Project name", "linker-tools")}
						<input
							name="project_search"
							type="search"
							maxLength={MAX_PROJECT_TITLE_LENGTH}
							defaultValue={titleQuery}
						/>
					</label>
					<button className="sc-button" type="submit">
						{__("Search projects", "linker-tools")}
					</button>
				</form>
			)}
			{index.isPending && (
				<p role="status">{__("Loading projects…", "linker-tools")}</p>
			)}
			{index.isError && (
				<Notice error>
					<p>{__("Saved projects could not be loaded.", "linker-tools")}</p>
					<button className="sc-button" onClick={recheck}>
						{__("Try again", "linker-tools")}
					</button>
				</Notice>
			)}
			{!index.isPending && !index.isError && !projects.length && (
				<p className="sc-muted" role="status">
					{titleQuery
						? __("No matching projects.", "linker-tools")
						: __("No saved projects yet.", "linker-tools")}
				</p>
			)}
			<div role="list">
				{projects.map((item) => (
					<div role="listitem" key={item.id}>
						<div className="sc-section-head">
							<div>
								<h3 id={`sc-project-${item.id}`}>{item.title}</h3>
								<p className="sc-muted">
									{__("Last updated", "linker-tools")}{" "}
									<time
										dateTime={new Date(item.updated_at * 1000).toISOString()}
									>
										{new Intl.DateTimeFormat(locale, {
											dateStyle: "medium",
										}).format(new Date(item.updated_at * 1000))}
									</time>
								</p>
							</div>
							<div className="sc-actions">
								{projectIndex && (
									<a
										className="sc-button sc-primary"
										href={`?project=${item.id}&guided=inquiry#sc-system`}
									>
										{__("Compare options", "linker-tools")}
									</a>
								)}
								<button
									className="sc-button"
									type="button"
									onClick={() => select(item.id)}
								>
									{__("Open project", "linker-tools")}
								</button>
								<button
									className="sc-button"
									type="button"
									aria-label={sprintf(
										__("Delete project %s", "linker-tools"),
										item.title,
									)}
									disabled={deleteBusy || index.isRefetching}
									onClick={() => confirm(item.id)}
								>
									<Icon name="trash" />
								</button>
							</div>
						</div>
						{confirmingDelete === item.id && (
							<div
								className="sc-card"
								role="group"
								aria-label={__("Delete this project", "linker-tools")}
							>
								<p>
									{sprintf(
										__(
											'Delete the project "%s" at revision %d?',
											"linker-tools",
										),
										item.title,
										item.revision,
									)}
								</p>
								<p>
									{__(
										"All of its revisions, runs and stored inputs are removed from the workspace. A project handed to the Linker team as an inquiry cannot be deleted.",
										"linker-tools",
									)}
								</p>
								<div className="sc-actions">
									<button
										className="sc-button sc-button-danger"
										disabled={deleteBusy}
										onClick={() => {
											void remove(item);
										}}
									>
										{deleteBusy
											? __("Deleting…", "linker-tools")
											: deleteFailure?.id === item.id
												? __("Try deleting again", "linker-tools")
												: __("Delete project", "linker-tools")}
									</button>
									<button
										className="sc-button"
										disabled={deleteBusy}
										onClick={cancel}
									>
										{__("Cancel", "linker-tools")}
									</button>
								</div>
								{deleteFailure?.id === item.id && (
									<Notice error>
										<p>
											{deleteFailure.kind === "handoff"
												? __(
														"This project was handed to the Linker team as an inquiry and cannot be deleted.",
														"linker-tools",
													)
												: deleteFailure.kind === "changed"
													? __(
															"This project changed before it could be deleted. The list now shows the current revision; deleting uses that revision the next time.",
															"linker-tools",
														)
													: __(
															"The project could not be deleted. Nothing was removed; you can try again.",
															"linker-tools",
														)}
										</p>
									</Notice>
								)}
							</div>
						)}
					</div>
				))}
			</div>
			{index.hasNextPage && (
				<button
					className="sc-button"
					disabled={index.isFetchingNextPage}
					onClick={() => {
						void index.fetchNextPage();
					}}
				>
					{__("More projects", "linker-tools")}
				</button>
			)}
		</section>
	);
}
