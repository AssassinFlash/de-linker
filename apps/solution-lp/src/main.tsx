import React from "react";
import { createRoot } from "react-dom/client";
import "./styles.css";
import { App } from "./App";

import { recordArrival, trackStart } from "./landing";

const rootEl = document.getElementById("root");
if (rootEl) {
	recordArrival();
	document.addEventListener("focusin", trackStart);
	createRoot(rootEl).render(
		<React.StrictMode>
			<App />
		</React.StrictMode>,
	);
}
