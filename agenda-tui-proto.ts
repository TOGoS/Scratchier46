#!/usr/bin/env -S deno run --allow-read
// Minimal agenda TUI prototype (C15009).
// Reads one or more TEF-ish task/note files and shows a live "what now" view.
// No task-editing input; press q (or Ctrl+C) to quit.

type EntryKind = "task" | "note" | "log" | "project" | "menu" | "option" | "suggestion" | "unknown";

interface Entry {
	kind: EntryKind;
	id?: string;
	shortDescription: string;
	status?: string;
	due?: string;
	scheduled?: string;
	estimate?: string;
	context?: string;
	energy?: string;
	key?: string;
	menu?: string;
	duration?: string;
	body: string[];
	sourceFile: string;
}

function parseTef(text: string, sourceFile: string): Entry[] {
	const lines = text.replace(/\r\n?/g, "\n").split("\n");
	const entries: Entry[] = [];
	let current: Entry | undefined;
	let inHeader = false;

	function flush(): void {
		if (current) {
			// Trim trailing blank body lines.
			while (current.body.length > 0 && current.body[current.body.length - 1] === "") {
				current.body.pop();
			}
			entries.push(current);
			current = undefined;
		}
	}

	for (const line of lines) {
		const m = line.match(/^=([a-zA-Z0-9_-]+)(?:\s+(.*))?$/);
		if (m) {
			flush();
			const kind = m[1] as EntryKind;
			const rest = (m[2] ?? "").trim();
			current = {
				kind,
				id: rest || undefined,
				shortDescription: rest || "(untitled)",
				body: [],
				sourceFile,
			};
			inHeader = true;
			continue;
		}
		if (!current) continue;
		if (inHeader) {
			if (line.trim() === "") {
				inHeader = false;
				continue;
			}
			// Status lines: status[/<datetime>]: <status>[ ; <comment>]
			// Datetime may contain colons, so handle before generic key:value split.
			const statusKv = line.match(/^(status(?:\/[^\s]+)?)\s*:\s*(.*)$/);
			if (statusKv) {
				// Keep the last one seen as current status.
				current.status = statusKv[2].trim();
				continue;
			}
			const kv = line.match(/^([^:]+?)\s*:\s*(.*)$/);
			if (kv) {
				const key = kv[1].trim();
				const value = kv[2].trim();
				switch (key) {
					case "short-description":
					case "title":
						current.shortDescription = value;
						break;
					case "due":
						current.due = value;
						break;
					case "scheduled":
						current.scheduled = value;
						break;
					case "estimate":
						current.estimate = value;
						break;
					case "context":
						current.context = value;
						break;
					case "energy":
						current.energy = value;
						break;
					case "key":
						current.key = value;
						break;
					case "menu":
						current.menu = value;
						break;
					case "duration":
						current.duration = value;
						break;
					default:
						// Keep unknown header fields as body-ish context for now.
						current.body.push(`${key}: ${value}`);
						break;
				}
				continue;
			}
			// Non key/value line ends header.
			inHeader = false;
		}
		current.body.push(line);
	}
	flush();
	return entries;
}

function parseWhen(value: string | undefined): Date | undefined {
	if (!value) return undefined;
	// Accept "YYYY-MM-DDTHH:MM" and similar local-ish forms.
	const d = new Date(value);
	if (!Number.isNaN(d.getTime())) return d;
	// Try date-only as local midnight.
	const m = value.match(/^(\d{4})-(\d{2})-(\d{2})$/);
	if (m) return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]), 0, 0, 0);
	return undefined;
}

function fmtWhen(d: Date): string {
	const pad = (n: number) => String(n).padStart(2, "0");
	return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function fmtClock(d: Date): string {
	const pad = (n: number) => String(n).padStart(2, "0");
	return `${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
}

function minutesUntil(d: Date, now: Date): number {
	return Math.round((d.getTime() - now.getTime()) / 60000);
}

function statusCode(status: string | undefined): string | undefined {
	if (!status) return undefined;
	// Support "status[/<datetime>]: <status>[ ; <comment>]".
	// Also tolerate values like "status: done" as seen in some TEF forms.
	let code = status.split(";", 1)[0].trim();
	const m = code.match(/^status\s*:\s*(.*)$/i);
	if (m) code = m[1].trim();
	code = code.toLowerCase();
	return code || undefined;
}

function isDone(status: string | undefined): boolean {
	const s = statusCode(status);
	if (!s) return false;
	return s === "done" || s === "cancelled" || s === "canceled";
}

function isActionableTask(e: Entry): boolean {
	return e.kind === "task" && !isDone(e.status);
}

function scoreTask(e: Entry, now: Date): number {
	// Lower score = higher priority. Deliberately simple/transparent.
	let score = 1000;
	const due = parseWhen(e.due);
	const scheduled = parseWhen(e.scheduled);
	if (due) {
		const mins = minutesUntil(due, now);
		score = Math.min(score, mins <= 0 ? -10000 + mins : mins);
	}
	if (scheduled) {
		const mins = minutesUntil(scheduled, now);
		// Scheduled items become relevant around their time.
		const scheduledScore = mins <= 0 ? 500 + Math.max(mins, -120) : 500 + mins;
		score = Math.min(score, scheduledScore);
	}
	if (statusCode(e.status) === "in-progress") score -= 50;
	return score;
}

function parseDurationMinutes(value: string | undefined): number | undefined {
	if (!value) return undefined;
	const m = value.trim().match(/^(\d+)\s*([smhd])$/i);
	if (!m) return undefined;
	const n = Number(m[1]);
	const unit = m[2].toLowerCase();
	if (unit === "s") return n / 60;
	if (unit === "m") return n;
	if (unit === "h") return n * 60;
	if (unit === "d") return n * 60 * 24;
	return undefined;
}

function fmtCountdown(totalSeconds: number): string {
	const s = Math.max(0, Math.floor(totalSeconds));
	const mm = Math.floor(s / 60);
	const ss = s % 60;
	return `${String(mm).padStart(2, "0")}:${String(ss).padStart(2, "0")}`;
}

function isMenuEntry(e: Entry): boolean {
	return e.kind === "menu";
}

function isOptionEntry(e: Entry): boolean {
	return e.kind === "option" || e.kind === "suggestion";
}

function menuOptions(entries: Entry[], menuId: string | undefined): Entry[] {
	return entries.filter((e) => isOptionEntry(e) && (menuId === undefined || e.menu === menuId || (!e.menu && menuId === "help")));
}

function reason(e: Entry, now: Date): string {
	const parts: string[] = [];
	const due = parseWhen(e.due);
	const scheduled = parseWhen(e.scheduled);
	if (due) {
		const mins = minutesUntil(due, now);
		if (mins < 0) parts.push(`overdue by ${Math.abs(mins)}m`);
		else if (mins === 0) parts.push("due now");
		else parts.push(`due in ${mins}m (${fmtWhen(due)})`);
	}
	if (scheduled) {
		const mins = minutesUntil(scheduled, now);
		if (Math.abs(mins) <= 15) parts.push(`scheduled ${fmtWhen(scheduled)}`);
		else if (mins < 0) parts.push(`scheduled ${Math.abs(mins)}m ago`);
		else parts.push(`scheduled in ${mins}m`);
	}
	if (e.estimate) parts.push(`est ${e.estimate}`);
	if (e.context) parts.push(`@${e.context}`);
	if (e.energy) parts.push(`${e.energy} energy`);
	const sc = statusCode(e.status);
	if (sc) parts.push(sc);
	if (parts.length === 0) parts.push("no due/scheduled time");
	return parts.join(", ");
}

function padRight(s: string, n: number): string {
	if (s.length >= n) return s.slice(0, n);
	return s + " ".repeat(n - s.length);
}

function truncate(s: string, n: number): string {
	if (n <= 0) return "";
	if (s.length <= n) return s;
	if (n <= 1) return s.slice(0, n);
	return s.slice(0, n - 1) + "…";
}

type Screen =
	| { kind: "main" }
	| { kind: "menu"; menuId: string }
	| { kind: "option"; optionId: string; startedAtMs: number };

function renderFrame(entries: Entry[], now: Date, sourceFiles: readonly string[], screen: Screen): string {
	let columns = 100;
	let rows = 30;
	try {
		if (Deno.stdout.isTerminal && Deno.stdout.isTerminal()) {
			const size = Deno.consoleSize();
			columns = size.columns;
			rows = size.rows;
		}
	} catch {
		// Not a TTY (or no permission/size); keep defaults.
	}
	const width = Math.max(60, columns);
	const height = Math.max(12, rows);
	const lines: string[] = [];

	const sourceLabel = sourceFiles.length === 1
		? sourceFiles[0]
		: `${sourceFiles.length} files`;
	lines.push(truncate(`Agenda prototype (C15009)  now: ${fmtClock(now)}  source: ${sourceLabel}`, width));
	if (sourceFiles.length > 1) {
		lines.push(truncate(`Sources: ${sourceFiles.join(", ")}`, width));
	}

	if (screen.kind === "main") {
		lines.push(truncate("Updates every second. F1 help. q (or Ctrl+C) quit.", width));
		lines.push("-".repeat(Math.min(width, 80)));

		const tasks = entries.filter(isActionableTask).sort((a, b) => {
			const sa = scoreTask(a, now);
			const sb = scoreTask(b, now);
			if (sa !== sb) return sa - sb;
			return (a.id ?? "").localeCompare(b.id ?? "");
		});

		lines.push("NOW / NEXT");
		if (tasks.length === 0) {
			lines.push("  (no actionable tasks)");
		} else {
			const max = Math.min(tasks.length, 6);
			for (let i = 0; i < max; i++) {
				const t = tasks[i];
				const marker = i === 0 ? "->" : "  ";
				const label = `${marker} ${t.id ?? "?"}  ${t.shortDescription}`;
				lines.push(truncate(label, width));
				lines.push(truncate(`     ${reason(t, now)}`, width));
			}
		}

		lines.push("");
		lines.push("NOTES");
		const notes = entries.filter((e) => e.kind === "note");
		if (notes.length === 0) {
			lines.push("  (no notes)");
		} else {
			for (const n of notes.slice(0, 4)) {
				lines.push(truncate(`   ${n.id ?? "?"}  ${n.shortDescription}`, width));
				const body = n.body.find((l) => l.trim() !== "");
				if (body) lines.push(truncate(`     ${body.trim()}`, width));
			}
		}
	} else if (screen.kind === "menu") {
		const menu = entries.find((e) => isMenuEntry(e) && (e.id === screen.menuId || e.shortDescription === screen.menuId));
		const title = menu?.shortDescription ?? "Help / Circumstances";
		lines.push(truncate(`${title}  (Esc back, q quit)`, width));
		lines.push("-".repeat(Math.min(width, 80)));
		if (menu?.body?.length) {
			for (const b of menu.body) {
				if (b.trim() !== "") lines.push(truncate(b, width));
			}
			lines.push("");
		}
		const options = menuOptions(entries, screen.menuId);
		if (options.length === 0) {
			lines.push("  (no options defined; add =option entries with menu/key in a TEF file)");
		} else {
			for (const o of options) {
				const key = o.key ? `[${o.key}]` : "[ ]";
				const dur = o.duration ? ` (${o.duration})` : "";
				lines.push(truncate(`  ${key} ${o.shortDescription}${dur}`, width));
			}
		}
		lines.push("");
		lines.push("Press a key to view a suggestion. Esc returns to agenda.");
	} else if (screen.kind === "option") {
		const option = entries.find((e) => isOptionEntry(e) && e.id === screen.optionId);
		const title = option?.shortDescription ?? screen.optionId;
		lines.push(truncate(`${title}  (Esc back)`, width));
		lines.push("-".repeat(Math.min(width, 80)));
		const durMin = parseDurationMinutes(option?.duration);
		if (durMin !== undefined) {
			const elapsedSec = (now.getTime() - screen.startedAtMs) / 1000;
			const remaining = durMin * 60 - elapsedSec;
			if (remaining > 0) {
				lines.push(`Countdown: ${fmtCountdown(remaining)} remaining (${option?.duration})`);
			} else {
				lines.push(`Countdown: done (${option?.duration})`);
			}
			lines.push("");
		}
		if (option?.body?.length) {
			for (const b of option.body) lines.push(truncate(b, width));
		} else {
			lines.push("(no details)");
		}
		lines.push("");
		lines.push("Esc returns to help menu. q quits.");
	}

	// Pad/fill to screen so old content is overwritten.
	const maxLines = Math.max(1, height - 1);
	while (lines.length < maxLines) lines.push("");
	return lines.slice(0, maxLines).map((l) => padRight(truncate(l, width), width)).join("\n");
}

async function loadEntries(paths: readonly string[]): Promise<Entry[]> {
	const all: Entry[] = [];
	for (const path of paths) {
		try {
			const text = await Deno.readTextFile(path);
			all.push(...parseTef(text, path));
		} catch {
			// Keep going; missing/unreadable files shouldn't kill the view.
		}
	}
	return all;
}

function defaultSourceFiles(): string[] {
	// Prefer the renamed demo file; fall back to the original prototype name.
	// Check cwd first (common case), then alongside the script.
	const candidates = [
		"./demo-agenda.tef",
		"./agenda-proto.tef",
		new URL("./demo-agenda.tef", import.meta.url).pathname,
		new URL("./agenda-proto.tef", import.meta.url).pathname,
	];
	const seen = new Set<string>();
	for (const p of candidates) {
		if (seen.has(p)) continue;
		seen.add(p);
		try {
			Deno.statSync(p);
			return [p];
		} catch {
			// try next
		}
	}
	return ["./demo-agenda.tef"];
}

async function main(): Promise<void> {
	const sourceFiles = Deno.args.length > 0 ? [...Deno.args] : defaultSourceFiles();
	let entries = await loadEntries(sourceFiles);
	const lastMtimes = new Map<string, number>();

	// Poll source files for changes so edits show up live.
	const pollSources = async () => {
		let changed = false;
		let sawAny = false;
		for (const path of sourceFiles) {
			try {
				const stat = await Deno.stat(path);
				sawAny = true;
				const mtime = stat.mtime?.getTime() ?? 0;
				if (lastMtimes.get(path) !== mtime) {
					lastMtimes.set(path, mtime);
					changed = true;
				}
			} catch {
				// If a file disappears temporarily, keep last good entries.
				if (lastMtimes.has(path)) {
					lastMtimes.delete(path);
					changed = true;
				}
			}
		}
		if (changed || (entries.length === 0 && sawAny)) {
			entries = await loadEntries(sourceFiles);
		}
	};

	await pollSources();

	const encoder = new TextEncoder();
	const write = async (s: string) => {
		await Deno.stdout.write(encoder.encode(s));
	};

	// Enter alternate screen + hide cursor.
	await write("\x1b[?1049h\x1b[?25l");

	let stopped = false;
	let rawMode = false;
	const cleanup = async () => {
		if (stopped) return;
		stopped = true;
		try {
			if (rawMode) {
				Deno.stdin.setRaw(false);
				rawMode = false;
			}
		} catch {
			// ignore
		}
		try {
			await write("\x1b[?25h\x1b[?1049l");
		} catch {
			// ignore
		}
	};

	const onSignal = () => {
		void cleanup().then(() => Deno.exit(0));
	};
	try {
		Deno.addSignalListener("SIGINT", onSignal);
		Deno.addSignalListener("SIGTERM", onSignal);
	} catch {
		// Signal listeners may be unavailable in some environments.
	}

	let screen: Screen = { kind: "main" };

	// Minimal input: q/Ctrl+C quit, F1 opens help, Esc backs out, letter selects option.
	if (Deno.stdin.isTerminal && Deno.stdin.isTerminal()) {
		try {
			Deno.stdin.setRaw(true);
			rawMode = true;
			(async () => {
				const buf = new Uint8Array(16);
				while (!stopped) {
					const n = await Deno.stdin.read(buf);
					if (n === null) break;
					for (let i = 0; i < n; i++) {
						const b = buf[i];
						if (b === 3 /* Ctrl+C */ || b === 113 /* q */ || b === 81 /* Q */) {
							await cleanup();
							Deno.exit(0);
						}
						if (b === 27 /* ESC */) {
							// F1 is ESC O P or ESC [ 1 1 ~ on common terminals.
							if (i + 2 < n && buf[i + 1] === 79 /* O */ && buf[i + 2] === 80 /* P */) {
								screen = { kind: "menu", menuId: "help" };
								i += 2;
								continue;
							}
							if (i + 4 < n && buf[i + 1] === 91 /* [ */ && buf[i + 2] === 49 && buf[i + 3] === 49 && buf[i + 4] === 126) {
								screen = { kind: "menu", menuId: "help" };
								i += 4;
								continue;
							}
							// Plain Esc: go back.
							if (screen.kind === "option") screen = { kind: "menu", menuId: "help" };
							else screen = { kind: "main" };
							continue;
						}
						// Single-letter option selection on menu screen.
						if (screen.kind === "menu") {
							const ch = String.fromCharCode(b).toLowerCase();
							if ((ch >= "a" && ch <= "z") || (ch >= "0" && ch <= "9")) {
								const options = menuOptions(entries, screen.menuId);
								const match = options.find((o) => (o.key ?? "").toLowerCase() === ch);
								if (match?.id) {
									screen = { kind: "option", optionId: match.id, startedAtMs: Date.now() };
								}
							}
						}
					}
				}
			})().catch(() => {/* ignore */});
		} catch {
			// Raw input unavailable; signals still work.
		}
	}

	try {
		while (!stopped) {
			await pollSources();
			const frame = renderFrame(entries, new Date(), sourceFiles, screen);
			// Home cursor and draw full frame.
			await write("\x1b[H" + frame);
			await new Promise((r) => setTimeout(r, 1000));
		}
	} finally {
		await cleanup();
	}
}

if (import.meta.main) {
	await main();
}
