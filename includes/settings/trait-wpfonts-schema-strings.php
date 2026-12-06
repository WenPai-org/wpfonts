<?php
/**
 * Localized UI string dictionary for WPFonts_Schema.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Schema_Strings_Trait {

	/**
	 * Kit UI strings in the wpfonts text domain.
	 *
	 * @return array<string, string>
	 */
	public static function strings() {
		return array(
			'on'                     => __( '已开启', 'wpfonts' ),
			'off'                    => __( '未开启', 'wpfonts' ),
			'secret_saved'           => __( '已保存一个值，出于安全不会显示。留空表示不修改。', 'wpfonts' ),
			'secret_empty'           => __( '还没有填写。', 'wpfonts' ),
			'secret_clear'           => __( '清除已保存的值', 'wpfonts' ),
			'secret_show'            => __( '显示', 'wpfonts' ),
			'secret_hide'            => __( '隐藏', 'wpfonts' ),
			'secret_multiline'       => __( '暂时无法保存密钥，请填写单行的值。', 'wpfonts' ),
			'media_select'           => __( '选择', 'wpfonts' ),
			'media_clear'            => __( '清除', 'wpfonts' ),
			'media_empty'            => __( '未选择', 'wpfonts' ),
			'saved'                  => __( '设置已保存。', 'wpfonts' ),
			'saving'                 => __( '正在保存…', 'wpfonts' ),
			'partial_saved'          => __( '其余设置已保存。', 'wpfonts' ),
			/* translators: %d: number of fields that were not saved. */
			'invalid'                => __( '暂时无法保存 %d 项设置，请按字段下的提示修改。', 'wpfonts' ),
			/* translators: %d: total number of fields with errors. */
			'invalid_more'           => __( '等 %d 项', 'wpfonts' ),
			'invalid_value'          => __( '这一项的值无效，已保留原来的设置。', 'wpfonts' ),
			'follow_global'          => __( '跟随全局设置', 'wpfonts' ),
			/* translators: %s: what would be listed, e.g. 文章类型. */
			'empty_choices'          => __( '还没有可选的%s。', 'wpfonts' ),
			/* translators: 1: hidden tab label, 2: first tab label. */
			'tab_hidden'             => __( '当前模式不需要%1$s的设置，已切回%2$s。', 'wpfonts' ),
			'action_busy'            => __( '正在处理', 'wpfonts' ),
			'action_ok'              => __( '已完成。', 'wpfonts' ),
			'action_failed'          => __( '暂时无法完成操作，请稍后再试。', 'wpfonts' ),
			'tab_expired'            => __( '暂时无法保存，页面已过期，请刷新后再试。', 'wpfonts' ),
			'action_denied'          => __( '暂时无法完成操作，请刷新页面后再试。', 'wpfonts' ),
			'confirm_needed'         => __( '暂时无法完成操作，请先勾选确认。', 'wpfonts' ),
			'invalid_email'          => __( '请填写有效的邮箱地址。', 'wpfonts' ),
			'invalid_url'            => __( '请填写以 http:// 或 https:// 开头的地址。', 'wpfonts' ),
			'new_tab'                => __( '（在新标签页打开）', 'wpfonts' ),
			'dismiss'                => __( '不再提示', 'wpfonts' ),
			/* translators: %s: the recommended product. Screen-reader only. */
			'dismiss_context'        => __( '：%s的推荐', 'wpfonts' ),
			'dismissed'              => __( '已关闭这条推荐。', 'wpfonts' ),
			'imported'               => __( '已导入设置。', 'wpfonts' ),
			/* translators: %d: number of fields that were not imported. */
			'imported-partial'       => __( '已导入设置，其中 %d 项无效，已保留原来的值。', 'wpfonts' ),
			'import-invalid'         => __( '暂时无法导入这份文件，请确认它是本插件导出的设置。', 'wpfonts' ),
			'import-newer'           => __( '暂时无法导入较新版本的设置，请先升级插件。', 'wpfonts' ),
			'import-size'            => __( '暂时无法导入这份文件，请确认文件小于 256 KB。', 'wpfonts' ),
			'reset'                  => __( '已恢复默认设置。', 'wpfonts' ),
			'reset-confirm'          => __( '暂时无法重置，请先勾选确认。', 'wpfonts' ),
			'import-confirm'         => __( '暂时无法导入，请先勾选确认。', 'wpfonts' ),
			'reset_confirm'          => __( '我已确认要把本插件的设置恢复为默认值', 'wpfonts' ),
			'tools_export_title'     => __( '导出设置', 'wpfonts' ),
			'tools_export_sub'       => __( '下载一份设置文件（JSON），不含密钥。', 'wpfonts' ),
			'tools_export_button'    => __( '导出设置', 'wpfonts' ),
			'tools_import_title'     => __( '导入设置', 'wpfonts' ),
			'tools_import_sub'       => __( '用之前导出的文件恢复设置。密钥保持不变。', 'wpfonts' ),
			'tools_import_button'    => __( '导入设置', 'wpfonts' ),
			'tools_import_file'      => __( '设置文件', 'wpfonts' ),
			'tools_import_confirm'   => __( '我已确认用这份文件覆盖当前设置', 'wpfonts' ),
			'tools_import_need_file' => __( '先选择文件', 'wpfonts' ),
			'tools_reset_title'      => __( '重置设置', 'wpfonts' ),
			/* translators: %s: in-page link labelled 导出一份. */
			'tools_reset_sub'        => __( '把本插件的设置恢复为默认值，不可撤销。建议先%s。', 'wpfonts' ),
			'tools_reset_export'     => __( '导出一份', 'wpfonts' ),
			'tools_reset_button'     => __( '重置设置', 'wpfonts' ),
			'tools_reset_clear'      => __( '同时清除已保存的密钥', 'wpfonts' ),
			'tools_reset_busy'       => __( '正在重置…', 'wpfonts' ),
			/* translators: %d: item position in the list. */
			'repeater_item'          => __( '第 %d 项', 'wpfonts' ),
			/* translators: %d: item position in the list. */
			'repeater_delete'        => __( '删除第 %d 项', 'wpfonts' ),
			'repeater_add'           => __( '添加一项', 'wpfonts' ),
			'repeater_move_up'       => __( '上移', 'wpfonts' ),
			'repeater_move_down'     => __( '下移', 'wpfonts' ),
			/* translators: 1: selected count, 2: total count. */
			'checkgroup_count'       => __( '已选 %1$d / %2$d', 'wpfonts' ),
			'checkgroup_all'         => __( '全选', 'wpfonts' ),
			'checkgroup_none'        => __( '清空', 'wpfonts' ),
			'catalog_filter'         => __( '过滤…', 'wpfonts' ),
			'entity_search'          => __( '搜索…', 'wpfonts' ),
			'entity_empty'           => __( '没有匹配的结果', 'wpfonts' ),
			'entity_clear'           => __( '清除', 'wpfonts' ),
			'file_choose'            => __( '选择文件', 'wpfonts' ),
			'file_drop'              => __( '拖入文件，或点击选择', 'wpfonts' ),
			'file_remove'            => __( '移除', 'wpfonts' ),
			'file_uploading'         => __( '上传中…', 'wpfonts' ),
			'file_failed'            => __( '上传失败', 'wpfonts' ),
			'tags_placeholder'       => __( '输入后回车添加', 'wpfonts' ),
			/* translators: %s: human-readable next run time. */
			'schedule_next'          => __( '下次运行：%s', 'wpfonts' ),
			'schedule_none'          => __( '未安排', 'wpfonts' ),
			'generate'               => __( '生成', 'wpfonts' ),
		);
	}
}
