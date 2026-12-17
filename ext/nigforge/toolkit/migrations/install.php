<?php
namespace nigforge\toolkit\migrations;

class install extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['nigforge_chat_enabled']);
	}

	public function update_schema()
	{
		return [
			'add_tables' => [
				$this->table_prefix . 'nigforge_chat_messages' => [
					'COLUMNS' => [
						'id' => ['UINT', null, 'auto_increment'],
						'channel' => ['VCHAR:32', ''],
						'user_id' => ['UINT', 0],
						'username' => ['VCHAR:255', ''],
						'message' => ['VCHAR:500', ''],
						'message_time' => ['TIMESTAMP', 0],
						'deleted' => ['BOOL', 0],
					],
					'PRIMARY_KEY' => 'id',
					'KEYS' => [
						'channel_time' => ['INDEX', ['channel', 'message_time']],
						'user_time' => ['INDEX', ['user_id', 'message_time']],
					],
				],
				$this->table_prefix . 'nigforge_chat_mentions' => [
					'COLUMNS' => [
						'id' => ['UINT', null, 'auto_increment'],
						'message_id' => ['UINT', 0],
						'user_id' => ['UINT', 0],
					],
					'PRIMARY_KEY' => 'id',
					'KEYS' => ['message_user' => ['INDEX', ['message_id', 'user_id']]],
				],
			],
		];
	}

	public function revert_schema()
	{
		return [
			'drop_tables' => [
				$this->table_prefix . 'nigforge_chat_mentions',
				$this->table_prefix . 'nigforge_chat_messages',
			],
		];
	}

	public function update_data()
	{
		return [
			['config.add', ['nigforge_chat_enabled', 1]],
			['config.add', ['nigforge_chat_guests', 1]],
			['config.add', ['nigforge_chat_load', 60]],
			['config.add', ['nigforge_chat_flood', 2]],
			['config.add', ['nigforge_chat_refresh', 4]],
			['config.add', ['nigforge_widgets_top', 1]],
			['config.add', ['nigforge_widgets_posts', 1]],
			['config.add', ['nigforge_widgets_topics', 1]],
			['config.add', ['nigforge_widgets_stats', 1]],
			['config.add', ['nigforge_widgets_items', 5]],
			['config.add', ['nigforge_profile_enabled', 1]],
			['config.add', ['nigforge_profile_avatar', 1]],
			['config.add', ['nigforge_profile_cover', 1]],
			['config.add', ['nigforge_media_size', 6]],
			['permission.add', ['u_nigforge_chat_view']],
			['permission.add', ['u_nigforge_chat_post']],
			['permission.add', ['m_nigforge_chat_moderate']],
			['permission.permission_set', ['REGISTERED', 'u_nigforge_chat_view', 'group']],
			['permission.permission_set', ['REGISTERED', 'u_nigforge_chat_post', 'group']],
			['permission.permission_set', ['GLOBAL_MODERATORS', 'm_nigforge_chat_moderate', 'group']],
			['permission.permission_set', ['ADMINISTRATORS', 'm_nigforge_chat_moderate', 'group']],
			['module.add', ['acp', 'ACP_EXTENSION_MANAGEMENT', [
				'module_basename' => '\nigforge\toolkit\acp\toolkit_module',
				'modes' => ['settings'],
			]]],
		];
	}

	public function revert_data()
	{
		return [
			['config.remove', ['nigforge_chat_enabled']],
			['config.remove', ['nigforge_chat_guests']],
			['config.remove', ['nigforge_chat_load']],
			['config.remove', ['nigforge_chat_flood']],
			['config.remove', ['nigforge_chat_refresh']],
			['config.remove', ['nigforge_widgets_top']],
			['config.remove', ['nigforge_widgets_posts']],
			['config.remove', ['nigforge_widgets_topics']],
			['config.remove', ['nigforge_widgets_stats']],
			['config.remove', ['nigforge_widgets_items']],
			['config.remove', ['nigforge_profile_enabled']],
			['config.remove', ['nigforge_profile_avatar']],
			['config.remove', ['nigforge_profile_cover']],
			['config.remove', ['nigforge_media_size']],
			['permission.remove', ['u_nigforge_chat_view']],
			['permission.remove', ['u_nigforge_chat_post']],
			['permission.remove', ['m_nigforge_chat_moderate']],
			['module.remove', ['acp', false, 'Nigforge Toolkit']],
		];
	}
}
