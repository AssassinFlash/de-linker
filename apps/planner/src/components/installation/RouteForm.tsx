import { useState } from "react";
import type {
	InstallationRoute,
	RoutePoint,
	Endpoint,
} from "../../domain/installation.ts";
import { installationId } from "../../domain/installation.ts";
import {
	GeometryForm,
	GeometryText,
	GeometryNumber,
} from "../design/GeometryForm.tsx";
import { NetworkViewport } from "./NetworkViewport.tsx";
import { __ } from "../../i18n.ts";

import {
	SourceChoice,
	Position,
	position,
	type NetworkFields,
} from "./NetworkFields.tsx";
export function RouteForm({
	locale,
	geometry,
	plan,
	cancel,
	onValidity,
	route,
	submit,
}: {
	route: InstallationRoute | null;
	submit: (value: InstallationRoute) => boolean;
} & NetworkFields) {
	const [points, setPoints] = useState<
			{ id: string; before: RoutePoint | null }[]
		>(
			route?.points.map((p) => ({ id: installationId("vertex"), before: p })) ??
				[],
		),
		[drawing, setDrawing] = useState(false);
	function endpoints(id: string) {
		const circuit = plan.circuits.find((c) => c.id === id);
		if (!circuit) return;
		const get = (e: Endpoint) =>
			plan.instances
				.find((d) => d.id === e.instance_id)!
				.ports.find((p) => p.id === e.port_id)!.position;
		setPoints((old) => [
			{ id: installationId("vertex"), before: get(circuit.start) },
			...old.slice(1, -1),
			{ id: installationId("vertex"), before: get(circuit.end) },
		]);
	}
	return (
		<GeometryForm
			title={__("Recorded route", "linker-tools")}
			locale={locale}
			cancel={cancel}
			onValidity={onValidity}
			submit={(v) =>
				submit({
					id: route?.id ?? installationId("route"),
					name: v.text("name"),
					source_id: v.text("source"),
					points: points.map((p) => position(v, p.id)),
					extra_length_m: v.number("extra", { optional: true, min: 0 }),
					extra_length_note: v.text("extra_note") || null,
				})
			}
			submitDisabled={points.length < 2}
		>
			<GeometryText
				name="name"
				label={__("Name", "linker-tools")}
				value={route?.name ?? ""}
			/>
			<SourceChoice
				geometry={geometry}
				{...(route ? { value: route.source_id } : {})}
			/>
			<label className="sc-field">
				<span>{__("Use current circuit endpoints", "linker-tools")}</span>
				<select value="" onChange={(e) => endpoints(e.currentTarget.value)}>
					<option value="">
						{__("Choose a circuit to set the endpoints", "linker-tools")}
					</option>
					{plan.circuits.map((c) => (
						<option key={c.id} value={c.id}>
							{c.name}
						</option>
					))}
				</select>
			</label>
			<p className="sc-field-help">
				{__(
					"Record every bend and vertical section in project metres. A blank height keeps the complete cable length unconfirmed.",
					"linker-tools",
				)}
			</p>
			<NetworkViewport
				geometry={geometry}
				plan={plan}
				draftPoints={points.flatMap((p) => (p.before ? [p.before] : []))}
				pick={
					drawing
						? (p) => {
								setPoints((old) =>
									old.length >= 2
										? [
												...old.slice(0, -1),
												{ id: installationId("vertex"), before: p },
												old.at(-1)!,
											]
										: [...old, { id: installationId("vertex"), before: p }],
								);
								setDrawing(false);
							}
						: undefined
				}
			/>
			<div className="sc-actions">
				<button
					type="button"
					className="sc-button"
					onClick={() => setDrawing((v) => !v)}
				>
					{drawing
						? __("Cancel", "linker-tools")
						: __("Pick a bend in plan view", "linker-tools")}
				</button>
				<button
					type="button"
					className="sc-text-button"
					onClick={() =>
						setPoints((old) =>
							old.length >= 2
								? [
										...old.slice(0, -1),
										{ id: installationId("vertex"), before: null },
										old.at(-1)!,
									]
								: [...old, { id: installationId("vertex"), before: null }],
						)
					}
				>
					{__("Add route point", "linker-tools")}
				</button>
			</div>
			{points.map((p, i) => (
				<fieldset key={p.id}>
					<legend>{i + 1}</legend>
					<Position prefix={p.id} value={p.before} locale={locale} />
					<button
						type="button"
						className="sc-text-button"
						onClick={() =>
							setPoints((old) => old.filter((_, index) => index !== i))
						}
					>
						{__("Remove route point", "linker-tools")}
					</button>
				</fieldset>
			))}
			<GeometryNumber
				name="extra"
				label={__("Additional length (m)", "linker-tools")}
				locale={locale}
				value={route?.extra_length_m ?? null}
				optional
			/>
			<GeometryText
				name="extra_note"
				label={__("Basis for additional length", "linker-tools")}
				value={route?.extra_length_note ?? ""}
				optional
				multiline
			/>
			<p className="sc-field-help">
				{__(
					"Enter 0 and its basis when the recorded path already includes all required length. No allowance is added automatically.",
					"linker-tools",
				)}
			</p>
		</GeometryForm>
	);
}
