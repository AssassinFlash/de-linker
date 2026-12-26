# #62 GoodWe ESA BACK-UP / STS compatibility copy · 定稿

状态：定稿（对抗评审，2026-12-25）。改动的客户可见文案位于
`plugins/linker-commerce/data/compatibility.json` 的 6 条 GoodWe ESA `kind: backup`
放行条件；运行时由 `tools/migrate/62-goodwe-esa-sts-backup.php` 绑定为 Woo 声明，
出现在工程 feed、方案屏与 Genie 事实中。

## 1. 新增与改写的串

| 位置 | EN 定稿 | DE 定稿 |
| --- | --- | --- |
| EHA-G20 内置 BACK-UP 端口（`included: true`，单相） | The single-phase ESA EHA-G20 inverter provides a built-in BACK-UP AC port for backup loads; an external transfer switch is optional and applies only to standalone single-inverter installations (ESA 3–10 kW user manual V1.8, PDF pp. 49, 98–99, 112). | Der einphasige Wechselrichter ESA EHA-G20 verfügt über einen integrierten BACK-UP-AC-Anschluss für Ersatzstromlasten; ein externer Umschalter ist optional und gilt ausschließlich für Einzelwechselrichter-Anlagen (ESA-3–10-kW-Benutzerhandbuch V1.8, PDF-S. 49, 98–99, 112). |
| ETA-G20 内置 BACK-UP 端口（`included: true`，三相） | The three-phase ESA ETA-G20 inverter provides a built-in BACK-UP AC port for backup loads; an external transfer switch is optional and applies only to standalone single-inverter installations (ESA 5–30 kW user manual V1.5, PDF pp. 51, 106–107, 119). | Der dreiphasige Wechselrichter ESA ETA-G20 verfügt über einen integrierten BACK-UP-AC-Anschluss für Ersatzstromlasten; ein externer Umschalter ist optional und gilt ausschließlich für Einzelwechselrichter-Anlagen (ESA-5–30-kW-Benutzerhandbuch V1.5, PDF-S. 51, 106–107, 119). |
| EHA-G20 可选 30 kW STS（`included: false`，`controller_product_id: 6529`） | Optional static transfer switch (≤ 4 ms switchover, 30 kW rated power / 63 A max grid and backup bypass, combined Smart-Port and BACK-UP load ≤ 30 kVA). Only the STS-version EHA-G20 inverter supports connection to the STS cabinet, and only in standalone single-inverter systems; install either one STS or a manual changeover switch, never both (STS 30/60 kW datasheet V1.1, pp. 1–2; ESA 3–10 kW user manual V1.8, PDF pp. 25, 28, 98, 112, 302). | Optionaler statischer Umschalter (Umschaltzeit ≤ 4 ms, 30 kW Nennleistung / max. 63 A Netz- und Ersatzstrom-Bypass, Summenlast an Smart-Port und BACK-UP ≤ 30 kVA). Nur die STS-Version des Wechselrichters EHA-G20 unterstützt den Anschluss an den STS-Schrank, ausschließlich in Einzelwechselrichter-Anlagen; entweder einen STS oder einen manuellen Umschalter einsetzen, niemals beides zugleich (Datenblatt STS 30/60 kW V1.1, S. 1–2; ESA-3–10-kW-Benutzerhandbuch V1.8, PDF-S. 25, 28, 98, 112, 302). |
| ETA-G20 可选 30 kW STS（`included: false`，`controller_product_id: 6529`） | Optional three-phase static transfer switch (≤ 4 ms switchover, 30 kW rated power / 43.5 A rated current at 400 V, 63 A max grid and backup bypass, combined Smart-Port and BACK-UP load ≤ 30 kVA). Applicable only to standalone single-inverter systems; install either one STS or a 4-pole manual changeover switch, never both (STS 30/60 kW datasheet V1.1, pp. 1–2; ESA 5–30 kW user manual V1.5, PDF pp. 30, 34, 106, 119). | Optionaler dreiphasiger statischer Umschalter (Umschaltzeit ≤ 4 ms, 30 kW Nennleistung / 43,5 A Nennstrom bei 400 V, max. 63 A Netz- und Ersatzstrom-Bypass, Summenlast an Smart-Port und BACK-UP ≤ 30 kVA). Nur für Einzelwechselrichter-Anlagen zulässig; entweder einen STS oder einen 4-poligen manuellen Umschalter einsetzen, niemals beides zugleich (Datenblatt STS 30/60 kW V1.1, S. 1–2; ESA-5–30-kW-Benutzerhandbuch V1.5, PDF-S. 30, 34, 106, 119). |
| EHA-G20 可选 60 kW STS（`included: false`，`controller_product_id: 6530`） | Optional static transfer switch for 63–100 A grid pass-through (≤ 4 ms switchover, 60 kW rated power / 100 A max grid and backup bypass, combined Smart-Port and BACK-UP load ≤ 60 kVA; inverter input port rated 30 kW / 43.5 A at 400 V, 63 A max per STS datasheet V1.1, p. 2). Only the STS-version EHA-G20 inverter supports connection to the STS cabinet, and only in standalone single-inverter systems; install either one STS or a manual changeover switch, never both (STS 30/60 kW datasheet V1.1, pp. 1–2; ESA 3–10 kW user manual V1.8, PDF pp. 25, 28, 98, 112, 302). | Optionaler statischer Umschalter für 63–100 A Netzdurchleitung (Umschaltzeit ≤ 4 ms, 60 kW Nennleistung / max. 100 A Netz- und Ersatzstrom-Bypass, Summenlast an Smart-Port und BACK-UP ≤ 60 kVA; Wechselrichtereingang 30 kW Nennleistung / 43,5 A Nennstrom bei 400 V, max. 63 A laut Datenblatt STS V1.1, S. 2). Nur die STS-Version des Wechselrichters EHA-G20 unterstützt den Anschluss an den STS-Schrank, ausschließlich in Einzelwechselrichter-Anlagen; entweder einen STS oder einen manuellen Umschalter einsetzen, niemals beides zugleich (Datenblatt STS 30/60 kW V1.1, S. 1–2; ESA-3–10-kW-Benutzerhandbuch V1.8, PDF-S. 25, 28, 98, 112, 302). |
| ETA-G20 可选 60 kW STS（`included: false`，`controller_product_id: 6530`） | Optional three-phase static transfer switch for 63–100 A grid pass-through (≤ 4 ms switchover, 60 kW rated power / 87.0 A rated current at 400 V, 100 A max grid and backup bypass, combined Smart-Port and BACK-UP load ≤ 60 kVA; inverter input port rated 30 kW / 43.5 A at 400 V, 63 A max per STS datasheet V1.1, p. 2). Applicable only to standalone single-inverter systems; install either one STS or a 4-pole manual changeover switch, never both (STS 30/60 kW datasheet V1.1, pp. 1–2; ESA 5–30 kW user manual V1.5, PDF pp. 30, 34, 106, 119). | Optionaler dreiphasiger statischer Umschalter für 63–100 A Netzdurchleitung (Umschaltzeit ≤ 4 ms, 60 kW Nennleistung / 87,0 A Nennstrom bei 400 V, max. 100 A Netz- und Ersatzstrom-Bypass, Summenlast an Smart-Port und BACK-UP ≤ 60 kVA; Wechselrichtereingang 30 kW Nennleistung / 43,5 A Nennstrom bei 400 V, max. 63 A laut Datenblatt STS V1.1, S. 2). Nur für Einzelwechselrichter-Anlagen zulässig; entweder einen STS oder einen 4-poligen manuellen Umschalter einsetzen, niemals beides zugleich (Datenblatt STS 30/60 kW V1.1, S. 1–2; ESA-5–30-kW-Benutzerhandbuch V1.5, PDF-S. 30, 34, 106, 119). |

## 2. 对抗评审记录

- **初稿 → 对抗评审 → 定稿**：初稿（`75aa446fb`）在两条 `included: true` 行写入未绑定的
  `GW30K-STS-G10` / `GW60K-STS-G10` SKU 名称、STS 电流数字和住宅口径 `whole-home`；
  四条可选行带 `max_units: 1`（`compatibility.schema.json` 的 `max_units` 仅用于
  `parallel_controller`），且 `applicability` 缺少 `controller_product_id`，导致两个
  互斥的可选 STS 在未选型 `single_converter` 查询中同时命中；部分 PDF 页码不实、
  德语 `Nennleistung` 与 `Nennstrom` 混用，并缺少 `EHA-G20` 的 `STS-version` 硬件限定。
  定稿逐项改为主源依据，两条内置行只陈述逆变器自身的 BACK-UP 端口和可选外置转换
  开关；四条可选行分别绑定 `controller_product_id` 6529 / 6530 并删除 `max_units`。
- **事实基准**：逐页核对原厂 PDF。
  - `GW_STS-30-60kW_Datasheet_EMEA-EN_V1.1.pdf` pp. 1–2：切换时间 ≤ 4 ms；
    30 kW / 60 kW 额定功率；400 V 下 43.5 A / 87.0 A 额定电流；63 A / 100 A 最大电网与
    备电旁路；Smart-Port 与 BACK-UP 合计负荷 ≤ 30 kVA / 60 kVA；
    逆变器输入端口 30 kW / 43.5 A（400 V）、最大 63 A（p. 2）；仅用于单逆变器，
    一个 STS 或手动转换开关二选一，不可同时安装。
  - `GW_ESA-3-10kW_User-Manual-EN_V1.8.pdf` pp. 25、28、49、98–99、112、302：
    内置 BACK-UP 交流端口（pp. 49、98–99、112），单逆变器外置转换开关说明，
    以及 p. 28 的 `STS-version` 硬件要求与 STS 连接/单逆变器限定（pp. 25、28、302）。
  - `GW_ESA-5-30kW_User-Manual-EN_V1.5.pdf` pp. 30、34、51、106–107、119：
    三相内置 BACK-UP 交流端口（pp. 51、106–107、119）与单逆变器/4 极手动转换开关说明
    （pp. 30、34、106、119）。
  所有引用页均在 6 行的 `documents` 中逐页登记，无未绑定页码。
- **EN 先行与 B2B 术语**：删除住宅用词 `whole-home`，改用 `backup loads`、
  `external transfer switch`、`standalone single-inverter installations`；两条内置行
  不再出现未绑定的 STS SKU 或 STS 电流规格，避免在被撤回的 SKU 上形成隐含依赖；
  `included: true` 仅陈述逆变器内置端口，外置转换开关明确标为 optional。
- **DE 独立撰写，非英文直译**：正式 Sie 体，无 du/dein；`Nennleistung`（功率）与
  `Nennstrom`（电流）严格分列：30 kW 对应 `Nennleistung`，43,5 A / 87,0 A 对应
  `Nennstrom bei 400 V`，60 kW 对应 `Nennleistung`，最大 63 A / 100 A 明确为
  `Netz- und Ersatzstrom-Bypass` 上限；`Wechselrichtereingang 30 kW Nennleistung / 43,5 A Nennstrom bei 400 V, max. 63 A laut Datenblatt STS V1.1, S. 2` 将端口上限
  归于 STS 数据表。`Ersatzstromlasten`、`Einzelwechselrichter-Anlagen`、
  `STS-Version des Wechselrichters EHA-G20`、`STS-Schrank` 与 `4-poligen manuellen Umschalter` 均为德语技术文案的独立表述。
- **硬件条件与互斥范围**：四条可选 EHA 行均保留 `Only the STS-version EHA-G20 inverter
  supports connection to the STS cabinet` / `Nur die STS-Version des Wechselrichters
  EHA-G20 unterstützt den Anschluss an den STS-Schrank` 硬件前提；四条可选行仅适用
  `single_converter`，且以 `controller_product_id` 6529 / 6530 绑定所选 STS。
  未选择 STS 的 `single_converter` 查询只返回 1 条内置行，两个互斥选项不会同时命中；
  `parallel_group` 即使带 `controller_product_id` 也只返回内置行。
- **撤回安全**：内置 `included: true` 行不再引用 `GW30K-STS-G10` / `GW60K-STS-G10`
  SKU、STS 电流或 STS 文档；撤回任一 STS 商品或文档不会撤销逆变器自身 BACK-UP
  端口的声明。可选行的 `controller_product_id` 同时让 Genie 依据声明渲染
  `Backup operation (single inverter, GW30K-STS-G10)` /
  `Ersatzstrombetrieb (ein Wechselrichter, GW30K-STS-G10)`，而不影响未选型查询。
- **Sie 体与禁词**：无 du/dein；无 `Warenkorb|Kasse|Artikel|Katalog|catalogue` 等
  商业禁词，无 `whole-home`，无“不是…而是…”式对照句式与三连排比；不涉及报价、
  发票或线下交易措辞。
- **英德同义**：EN/DE 对切换时间、额定功率/电流、最大旁路电流、组合负荷、逆变器
  输入端口上限、单逆变器范围、STS 或手动开关二选一及 `EHA-G20` `STS-version`
  硬件前提逐项对应；德语的 `Nennleistung` / `Nennstrom` 与英文 `rated power` /
  `rated current` 一一对应。
- **一处一实现**：6 条原文只在 `plugins/linker-commerce/data/compatibility.json`；
  `CompatibilityClaims` 与引擎从同一合同投影，`tools/migrate/62-goodwe-esa-sts-backup.php`
  只做绑定与写入；PHP 与 Python 测试共同锁定 17 个 ESA 机型与两个 STS 的查询范围。
- **结论**：通过，可上线。
