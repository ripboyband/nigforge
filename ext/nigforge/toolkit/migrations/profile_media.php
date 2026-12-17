<?php
namespace nigforge\toolkit\migrations;

class profile_media extends \phpbb\db\migration\migration
{
	static public function depends_on()
	{
		return ['\nigforge\toolkit\migrations\utf8mb4_fix'];
	}

	public function update_schema()
	{
		return [
			'add_tables' => [
				$this->table_prefix . 'nigforge_profile_media' => [
					'COLUMNS' => [
						'user_id' => ['UINT', 0],
						'avatar_path' => ['VCHAR:255', ''],
						'cover_path' => ['VCHAR:255', ''],
						'avatar_x' => ['UINT', 50],
						'avatar_y' => ['UINT', 50],
						'cover_x' => ['UINT', 50],
						'cover_y' => ['UINT', 50],
					],
					'PRIMARY_KEY' => 'user_id',
				],
			],
		];
	}

	public function revert_schema()
	{
		return [
			'drop_tables' => [$this->table_prefix . 'nigforge_profile_media'],
		];
	}

	public function revert_data()
	{
		return [
			['custom', [[$this, 'remove_media_files']]],
		];
	}

	public function remove_media_files()
	{
		$directory = dirname(__DIR__, 4) . '/images/nigforge_profiles';
		if (!is_dir($directory))
		{
			return;
		}
		foreach (glob($directory . '/*') ?: [] as $file)
		{
			if (is_file($file))
			{
				@unlink($file);
			}
		}
		@rmdir($directory);
	}
}
