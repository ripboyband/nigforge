<?php
namespace nigforge\toolkit\migrations;

class timestamp_fix extends \phpbb\db\migration\migration
{
	static public function depends_on()
	{
		return ['\nigforge\toolkit\migrations\install'];
	}

	public function update_schema()
	{
		return [
			'change_columns' => [
				$this->table_prefix . 'nigforge_chat_messages' => [
					'message_time' => ['TIMESTAMP', 0],
				],
			],
		];
	}

	public function revert_schema()
	{
		return [];
	}
}
