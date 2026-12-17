<?php
namespace nigforge\toolkit\acp;

class toolkit_module
{
	public $page_title;
	public $tpl_name;
	public $u_action;

	public function main($id, $mode)
	{
		global $phpbb_container;
		$config = $phpbb_container->get('config');
		$language = $phpbb_container->get('language');
		$request = $phpbb_container->get('request');
		$template = $phpbb_container->get('template');
		$language->add_lang('acp/toolkit', 'nigforge/toolkit');
		$this->tpl_name = 'acp_nigforge_toolkit';
		$this->page_title = 'Nigforge Toolkit';

		$fields = [
			'nigforge_chat_enabled' => [1, 0, 1],
			'nigforge_chat_guests' => [1, 0, 1],
			'nigforge_chat_load' => [60, 1, 500],
			'nigforge_chat_flood' => [2, 0, 3600],
			'nigforge_chat_refresh' => [4, 1, 300],
			'nigforge_widgets_top' => [1, 0, 1],
			'nigforge_widgets_posts' => [1, 0, 1],
			'nigforge_widgets_topics' => [1, 0, 1],
			'nigforge_widgets_stats' => [1, 0, 1],
			'nigforge_widgets_items' => [5, 1, 50],
			'nigforge_profile_enabled' => [1, 0, 1],
			'nigforge_profile_avatar' => [1, 0, 1],
			'nigforge_profile_cover' => [1, 0, 1],
			'nigforge_media_size' => [6, 1, 100],
		];
		if ($request->is_set_post('submit'))
		{
			if (!check_form_key('nigforge_toolkit'))
			{
				trigger_error($language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
			}
			foreach ($fields as $name => $limits)
			{
				$value = $request->variable($name, $limits[0]);
				if (filter_var($value, FILTER_VALIDATE_INT) === false)
				{
					trigger_error($language->lang('NIGFORGE_INVALID_INTEGER', $name) . adm_back_link($this->u_action), E_USER_WARNING);
				}
				$value = (int) $value;
				if ($value < $limits[1] || $value > $limits[2])
				{
					trigger_error($language->lang('NIGFORGE_INVALID_RANGE', $name) . adm_back_link($this->u_action), E_USER_WARNING);
				}
				$config->set($name, $value);
			}
			trigger_error($language->lang('CONFIG_UPDATED') . adm_back_link($this->u_action));
		}
		add_form_key('nigforge_toolkit');
		foreach ($fields as $name => $limits)
		{
			$template->assign_var(strtoupper($name), isset($config[$name]) ? (int) $config[$name] : $limits[0]);
		}
	}
}
