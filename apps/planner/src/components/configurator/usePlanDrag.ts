import type { PointerEvent as ReactPointerEvent } from "react";
import { useRef } from "react";
import type { Vec2 } from "../../domain/geometry.ts";

import type { RoofState } from "./useRoofState.ts";
export function usePlanDrag(state: RoofState) {
	const { commit } = state.project;
	const { geometry, blocked } = state.setup;
	const { select, tool } = state.sketch;
	const drag = useRef<{
		point: Vec2;
		id: string;
		kind: "array" | "obstacle" | "vertex";
		vertex: number | undefined;
	} | null>(null);
	function planPoint(
		svg: SVGSVGElement,
		clientX: number,
		clientY: number,
	): Vec2 | null {
		const transform = svg.getScreenCTM();
		if (!transform) return null;
		const point = svg.createSVGPoint();
		point.x = clientX;
		point.y = clientY;
		const local = point.matrixTransform(transform.inverse());
		return [local.x, local.y];
	}
	function startDrag(
		event: ReactPointerEvent<SVGPolygonElement | SVGCircleElement>,
		objectId: string,
		kind: "array" | "obstacle" | "vertex",
		vertex?: number,
	) {
		if (blocked || tool !== "select") return;
		event.stopPropagation();
		select(objectId);
		const svg = event.currentTarget.ownerSVGElement!;
		const point = planPoint(svg, event.clientX, event.clientY);
		if (!point) return;
		drag.current = {
			point,
			id: objectId,
			kind,
			vertex,
		};
		svg.setPointerCapture?.(event.pointerId);
	}
	function endDrag(event: ReactPointerEvent<SVGSVGElement>) {
		const active = drag.current;
		drag.current = null;
		if (!active || blocked) return;
		const point = planPoint(event.currentTarget, event.clientX, event.clientY);
		if (!point) return;
		const delta: Vec2 = [
			point[0] - active.point[0],
			point[1] - active.point[1],
		];
		if (!delta[0] && !delta[1]) return;
		if (active.kind === "array")
			commit({ type: "move_arrays", ids: [active.id], delta_uv: delta });
		else if (active.kind === "obstacle") {
			const old = geometry.obstacles.find((o) => o.id === active.id);
			if (old)
				commit({
					type: "put_obstacle",
					before: old,
					value: {
						...old,
						footprint_uv: old.footprint_uv.map(([u, v]) => [
							u + delta[0],
							v + delta[1],
						]),
					},
				});
		} else {
			const old = geometry.roofs.find((r) => r.id === active.id);
			if (old)
				commit({
					type: "put_roof",
					before: old,
					value: {
						...old,
						boundary_uv: old.boundary_uv.map((p, i) =>
							i === active.vertex ? point : p,
						),
					},
				});
		}
	}
	return { drag, planPoint, startDrag, endDrag };
}
