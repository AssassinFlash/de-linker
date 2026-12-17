import assert from "node:assert/strict";
import test from "node:test";
import { csvColumns } from "./csvColumns.ts";

const meter = (body: string) => new File([body], "site.csv");
test("meter column choices preserve exact CSV names without reading the entire series", async () => {
	const file = meter('\ufeffZeit;"Zähler; ""A""";B\r\n12:00;15;4\r\n');
	assert.deepEqual(await csvColumns(file, ";"), ["Zeit", 'Zähler; "A"', "B"]);
	assert.deepEqual(await csvColumns(meter("time\t value \n00:00\t3"), "\t"), [
		"time",
		" value ",
	]);
	assert.deepEqual(
		await csvColumns(meter("time,load\n" + "0,1\n".repeat(10000)), ","),
		["time", "load"],
	);
});
test("ambiguous, incomplete or unsupported headers never produce guessed choices", async () => {
	for (const source of [
		"time;load\n0;1",
		"time,time\n0,1",
		"time,\n0,1",
		'time,"load\n0,1',
		'time,"load"suffix\n0,1',
		"time," + "x".repeat(16384) + "\n0,1",
	]) {
		assert.equal(await csvColumns(meter(source), ","), null);
	}
});
