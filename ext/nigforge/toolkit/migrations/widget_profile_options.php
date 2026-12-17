<?php
namespace nigforge\toolkit\migrations;

class widget_profile_options extends \phpbb\db\migration\migration
{
	static public function depends_on()
	{
		return ['\nigforge\toolkit\migrations\profile_media'];
	}

	public function update_data()
	{
		return [
			['config.add', ['nigforge_widgets_stats', 1]],
			['config.add', ['nigforge_profile_enabled', 1]],
		];
	}

	public function revert_data()
	{
		return [
			['config.remove', ['nigforge_widgets_stats']],
			['config.remove', ['nigforge_profile_enabled']],
		];
	}
}
