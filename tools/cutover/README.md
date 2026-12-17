# 整包部署时保留指南与设备关联

`just cutover deploy` 和尚未完成切换的 `just cutover resume-deploy` 在首次改名前读取线上和待切换的 `linker-commerce/data/guide-equipment-mesh.json`。首次安装、保留已有条目的新增和只改 JSON 排版均可通过。

修改或移除已有条目时，发布器会核对两个文件的 SHA-256。线上文件须来自当前提交第一父链中该路径的历史版本，候选文件须与本次发布的 Git HEAD 完全一致。发布审批仍由原流程负责。

若出现 `reconcile live guide mappings before deploy`，按提示的指南标识比对线上内容，把应保留的映射纳入仓库并复核英德页面。旧检查点只可恢复原候选。源码发生变化后，应使用新的发布批次。已切换批次的验证、归档和 `rollback-deploy` 仍按[切换规范](../../docs/specs/17-cutover.md)执行。
