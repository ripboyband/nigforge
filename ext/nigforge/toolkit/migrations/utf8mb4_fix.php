<?php
namespace nigforge\toolkit\migrations;

class utf8mb4_fix extends \phpbb\db\migration\migration
{
	static public function depends_on()
	{
		return ['\nigforge\toolkit\migrations\timestamp_fix'];
	}

	public function update_schema()
	{
		return [];
	}

	public function update_data()
	{
		return [
			['custom', [[$this, 'convert_to_utf8mb4']]],
		];
	}

	public function convert_to_utf8mb4()
	{
		$this->db->sql_query('ALTER TABLE ' . $this->table_prefix . 'nigforge_chat_messages CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
		$this->db->sql_query('ALTER TABLE ' . $this->table_prefix . 'nigforge_chat_mentions CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
	}

	public function revert_schema()
	{
		return [];
	}
}
