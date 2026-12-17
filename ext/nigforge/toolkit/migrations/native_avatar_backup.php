<?php
namespace nigforge\toolkit\migrations;

class native_avatar_backup extends \phpbb\db\migration\migration
{
	static public function depends_on()
	{
		return ['\nigforge\toolkit\migrations\profile_media'];
	}

	public function update_schema()
	{
		return [
			'add_columns' => [
				$this->table_prefix . 'nigforge_profile_media' => [
					'avatar_native_backup' => ['VCHAR:255', ''],
					'avatar_native_type' => ['VCHAR:255', ''],
					'avatar_native_width' => ['UINT', 0],
					'avatar_native_height' => ['UINT', 0],
				],
			],
		];
	}

	public function revert_schema()
	{
		return [
			'drop_columns' => [
				$this->table_prefix . 'nigforge_profile_media' => [
					'avatar_native_backup',
					'avatar_native_type',
					'avatar_native_width',
					'avatar_native_height',
				],
			],
		];
	}

	public function update_data()
	{
		return [
			['custom', [[$this, 'initialize_native_avatar_backups']]],
		];
	}

	public function revert_data()
	{
		return [
			['custom', [[$this, 'restore_native_avatars']]],
		];
	}

	public function initialize_native_avatar_backups()
	{
		$sql = 'SELECT pm.user_id, pm.avatar_native_backup, u.user_avatar, u.user_avatar_type, u.user_avatar_width, u.user_avatar_height
			FROM ' . $this->table_prefix . 'nigforge_profile_media pm
			JOIN ' . USERS_TABLE . ' u ON u.user_id = pm.user_id';
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			if ($row['avatar_native_backup'] !== '')
			{
				continue;
			}
			$data = [
				'avatar_native_backup' => (string) $row['user_avatar'],
				'avatar_native_type' => (string) $row['user_avatar_type'],
				'avatar_native_width' => (int) $row['user_avatar_width'],
				'avatar_native_height' => (int) $row['user_avatar_height'],
			];
			$this->db->sql_query('UPDATE ' . $this->table_prefix . 'nigforge_profile_media SET ' . $this->db->sql_build_array('UPDATE', $data) . ' WHERE user_id = ' . (int) $row['user_id']);
		}
		$this->db->sql_freeresult($result);
	}

	public function restore_native_avatars()
	{
		$media_table = $this->table_prefix . 'nigforge_profile_media';
		$sql = 'SELECT * FROM ' . $media_table;
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$user_id = (int) $row['user_id'];
			$data = [
				'user_avatar' => (string) $row['avatar_native_backup'],
				'user_avatar_type' => (string) $row['avatar_native_type'],
				'user_avatar_width' => (int) $row['avatar_native_width'],
				'user_avatar_height' => (int) $row['avatar_native_height'],
			];
			$this->db->sql_query('UPDATE ' . USERS_TABLE . ' SET ' . $this->db->sql_build_array('UPDATE', $data) . ' WHERE user_id = ' . $user_id);

			$avatar_path = isset($this->config['avatar_path']) ? trim((string) $this->config['avatar_path'], '/') : 'images/avatars/upload';
			$avatar_salt = isset($this->config['avatar_salt']) ? (string) $this->config['avatar_salt'] : '';
			$native_avatar = $avatar_salt . '_' . $user_id . '.png';
			$native_avatar_dir = dirname(__DIR__, 4) . '/' . $avatar_path;
			foreach (['png', 'jpg', 'jpeg', 'gif', 'webp'] as $extension)
			{
				$file = $native_avatar_dir . '/' . $avatar_salt . '_' . $user_id . '.' . $extension;
				if (is_file($file) && $row['avatar_native_backup'] !== $user_id . '.' . $extension)
				{
					@unlink($file);
				}
			}
		}
		$this->db->sql_freeresult($result);
	}
}
