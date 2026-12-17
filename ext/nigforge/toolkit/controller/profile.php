<?php
namespace nigforge\toolkit\controller;

use Symfony\Component\HttpFoundation\JsonResponse;

class profile
{
	private $config;
	private $db;
	private $request;
	private $user;
	private $auth;
	private $language;
	private $helper;
	private $template;
	private $root_path;
	private $php_ext;
	private $table_prefix;

	public function __construct($config, $db, $request, $user, $auth, $language, $helper, $template, $root_path, $php_ext, $table_prefix)
	{
		$this->config = $config;
		$this->db = $db;
		$this->request = $request;
		$this->user = $user;
		$this->auth = $auth;
		$this->language = $language;
		$this->helper = $helper;
		$this->template = $template;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
		$this->table_prefix = $table_prefix;
	}

	private function media_table() { return $this->table_prefix . 'nigforge_profile_media'; }

	private function sync_native_avatar($user_id, $source_path)
	{
		if (!is_file($source_path) || !is_readable($source_path))
		{
			return false;
		}
		$image = @getimagesize($source_path);
		if (!$image)
		{
			return false;
		}
		$native_extension = 'png';
		$native_source = $source_path;
		$temp_source = '';
		if (($image[2] === IMAGETYPE_WEBP) && function_exists('imagecreatefromwebp'))
		{
			$temp_source = tempnam(sys_get_temp_dir(), 'evb-avatar-');
			if ($temp_source)
			{
				$temp_image = @imagecreatefromwebp($source_path);
				if ($temp_image)
				{
					imagepng($temp_image, $temp_source);
					imagedestroy($temp_image);
					$native_source = $temp_source;
				}
			}
		}
		else if ($image[2] === IMAGETYPE_JPEG)
		{
			$native_extension = 'jpg';
		}
		else if ($image[2] === IMAGETYPE_GIF)
		{
			$native_extension = 'gif';
		}

		$native_name = (int) $user_id . '.' . $native_extension;
		$avatar_path = isset($this->config['avatar_path']) ? trim((string) $this->config['avatar_path'], '/') : 'images/avatars/upload';
		$avatar_salt = isset($this->config['avatar_salt']) ? (string) $this->config['avatar_salt'] : '';
		$native_directory = $this->root_path . $avatar_path;
		if (!is_dir($native_directory) && !mkdir($native_directory, 0755, true))
		{
			if ($temp_source) @unlink($temp_source);
			return false;
		}
		$native_filename = $native_directory . '/' . $avatar_salt . '_' . $native_name;
		foreach (['png', 'jpg', 'jpeg', 'gif', 'webp'] as $old_extension)
		{
			$old_file = $native_directory . '/' . $avatar_salt . '_' . $user_id . '.' . $old_extension;
			if ($old_extension !== $native_extension && is_file($old_file))
			{
				@unlink($old_file);
			}
		}
		if (!@copy($native_source, $native_filename))
		{
			if ($temp_source) @unlink($temp_source);
			return false;
		}
		if ($temp_source) @unlink($temp_source);

		$sql = 'SELECT avatar_native_backup, avatar_native_type, avatar_native_width, avatar_native_height
			FROM ' . $this->media_table() . ' WHERE user_id = ' . (int) $user_id;
		$result = $this->db->sql_query($sql);
		$backup = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		if ($backup && $backup['avatar_native_backup'] === '')
		{
			$sql = 'SELECT user_avatar, user_avatar_type, user_avatar_width, user_avatar_height
				FROM ' . USERS_TABLE . ' WHERE user_id = ' . (int) $user_id;
			$result = $this->db->sql_query($sql);
			$current = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);
			if ($current)
			{
				$backup_data = [
					'avatar_native_backup' => (string) $current['user_avatar'],
					'avatar_native_type' => (string) $current['user_avatar_type'],
					'avatar_native_width' => (int) $current['user_avatar_width'],
					'avatar_native_height' => (int) $current['user_avatar_height'],
				];
				$this->db->sql_query('UPDATE ' . $this->media_table() . ' SET ' . $this->db->sql_build_array('UPDATE', $backup_data) . ' WHERE user_id = ' . (int) $user_id);
			}
		}

		$data = [
			'user_avatar' => $native_name,
			'user_avatar_type' => 'avatar.driver.upload',
			'user_avatar_width' => (int) $image[0],
			'user_avatar_height' => (int) $image[1],
		];
		$this->db->sql_query('UPDATE ' . USERS_TABLE . ' SET ' . $this->db->sql_build_array('UPDATE', $data) . ' WHERE user_id = ' . (int) $user_id);
		return $native_name;
	}

	private function error($message, $status = 400)
	{
		return new JsonResponse(['error' => $message], $status);
	}

	private function safe_url($url)
	{
		$url = trim((string) $url);
		if ($url === '')
		{
			return '';
		}
		if (!preg_match('#^https?://#i', $url))
		{
			$url = 'https://' . ltrim($url, '/');
		}
		return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
	}

	public function activity($user_id)
	{
		$user_id = (int) $user_id;
		$type = $this->request->variable('type', 'posts');
		$offset = max(0, $this->request->variable('offset', 0));
		$limit = min(25, max(1, $this->request->variable('limit', 25)));
		if (!in_array($type, ['posts', 'replies'], true))
		{
			return $this->error($this->language->lang('GENERAL_ERROR'), 400);
		}
		$sql = 'SELECT p.post_id, p.topic_id, p.forum_id, p.post_time, p.post_subject, p.post_text,
				p.bbcode_uid, p.bbcode_bitfield, p.enable_bbcode, p.enable_smilies, p.enable_magic_url,
				t.topic_title, t.topic_first_post_id
			FROM ' . POSTS_TABLE . ' p
			JOIN ' . TOPICS_TABLE . ' t ON t.topic_id = p.topic_id
			WHERE p.poster_id = ' . $user_id . ' AND p.post_visibility = ' . ITEM_APPROVED;
		if ($type === 'posts')
		{
			$sql .= ' AND p.post_id = t.topic_first_post_id';
		}
		else
		{
			$sql .= ' AND p.post_id <> t.topic_first_post_id';
		}
		$sql .= ' ORDER BY p.post_time DESC';
		$result = $this->db->sql_query_limit($sql, $limit, $offset);
		$items = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$parse_flags = 0;
			if ((int) $row['enable_bbcode']) $parse_flags |= OPTION_FLAG_BBCODE;
			if ((int) $row['enable_smilies']) $parse_flags |= OPTION_FLAG_SMILIES;
			if ((int) $row['enable_magic_url']) $parse_flags |= OPTION_FLAG_LINKS;
			$content = generate_text_for_display(
				$row['post_text'],
				$row['bbcode_uid'],
				$row['bbcode_bitfield'],
				$parse_flags,
				true
			);
			$content = strip_tags($content);
			if (mb_strlen($content) > 280)
			{
				$content = mb_substr($content, 0, 280) . '…';
			}
			$items[] = [
				'post_id' => (int) $row['post_id'],
				'topic_id' => (int) $row['topic_id'],
				'time' => (int) $row['post_time'],
				'title' => censor_text((string) $row['topic_title']),
				'subject' => censor_text((string) $row['post_subject']),
				'content' => $content,
				'url' => append_sid($this->root_path . 'viewtopic.' . $this->php_ext, 'p=' . (int) $row['post_id'] . '#p' . (int) $row['post_id']),
			];
		}
		$this->db->sql_freeresult($result);
		return new JsonResponse(['items' => $items, 'has_more' => count($items) === $limit]);
	}

	private function format_birthday($birthday)
	{
		if (!preg_match('/^(\s*\d{1,2})-(\s*\d{1,2})-(\d{4})$/', (string) $birthday, $matches))
		{
			return '';
		}
		$day = (int) trim($matches[1]);
		$month = (int) trim($matches[2]);
		$date = \DateTimeImmutable::createFromFormat('!d-m-Y', $day . '-' . $month . '-' . $matches[3]);
		return $date && $date->format('d-m-Y') === $day . '-' . $month . '-' . $matches[3]
			? $date->format('M j, Y')
			: '';
	}

	public function show($user_id)
	{
		if (!(int) $this->config['nigforge_profile_enabled'])
		{
			redirect(append_sid($this->root_path . 'memberlist.' . $this->php_ext, 'mode=viewprofile&amp;u=' . (int) $user_id));
		}
		redirect(append_sid($this->root_path . 'memberlist.' . $this->php_ext, 'mode=viewprofile&amp;u=' . (int) $user_id));
		\add_form_key('nigforge_profile_media');
		$user_id = (int) $user_id;
		$sql = 'SELECT user_id, username, user_colour, user_avatar, user_avatar_type, user_avatar_width, user_avatar_height,
				user_posts, user_regdate, user_lastvisit, user_allow_pm, group_id, user_rank, user_birthday,
				user_sig, user_sig_bbcode_uid, user_sig_bbcode_bitfield
			FROM ' . USERS_TABLE . ' WHERE user_id = ' . $user_id;
		$result = $this->db->sql_query($sql);
		$member = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		if (!$member)
		{
			throw new \phpbb\exception\http_exception(404, 'NO_USER');
		}

		$sql = 'SELECT * FROM ' . $this->media_table() . ' WHERE user_id = ' . $user_id;
		$result = $this->db->sql_query($sql);
		$media = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		$media = $media ?: ['avatar_path' => '', 'cover_path' => '', 'avatar_x' => 50, 'avatar_y' => 50, 'cover_x' => 50, 'cover_y' => 50];
		if (!empty($media['avatar_path']) && (
			empty($member['user_avatar'])
			|| $member['user_avatar_type'] !== 'avatar.driver.upload'
			|| !preg_match('/^' . preg_quote((string) $user_id, '/') . '\.(png|gif|jpe?g)$/i', (string) $member['user_avatar'])
		))
		{
			$source = $this->root_path . 'images/nigforge_profiles/' . basename($media['avatar_path']);
			$native_name = $this->sync_native_avatar($user_id, $source);
			if ($native_name)
			{
				$member['user_avatar'] = $native_name;
				$member['user_avatar_type'] = 'avatar.driver.upload';
			}
		}

		$sql = 'SELECT * FROM ' . PROFILE_FIELDS_DATA_TABLE . ' WHERE user_id = ' . $user_id;
		$result = $this->db->sql_query($sql);
		$fields = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		$fields = $fields ?: [];
		$signature = '';
		if (!empty($member['user_sig']))
		{
			$parse_flags = ($member['user_sig_bbcode_bitfield'] ? OPTION_FLAG_BBCODE : 0) | OPTION_FLAG_SMILIES;
			$signature = generate_text_for_display(
				$member['user_sig'],
				$member['user_sig_bbcode_uid'],
				$member['user_sig_bbcode_bitfield'],
				$parse_flags,
				true
			);
		}

		$avatar_row = [
			'avatar' => $member['user_avatar'],
			'avatar_type' => $member['user_avatar_type'],
			'avatar_width' => $member['user_avatar_width'],
			'avatar_height' => $member['user_avatar_height'],
		];
		$phpbb_avatar = !empty($media['avatar_path']) ? '' : phpbb_get_avatar($avatar_row, 'USER_AVATAR');
		$base_url = generate_board_url() . '/';
		$avatar_url = !empty($media['avatar_path']) ? $base_url . 'images/nigforge_profiles/' . rawurlencode(basename($media['avatar_path'])) : '';
		$cover_url = !empty($media['cover_path']) ? $base_url . 'images/nigforge_profiles/' . rawurlencode(basename($media['cover_path'])) : '';
		$role = '';
		$sql = 'SELECT rank_title FROM ' . RANKS_TABLE . ' WHERE rank_id = ' . (int) $member['user_rank'] . ' AND rank_special = 1';
		$result = $this->db->sql_query($sql);
		$rank = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		if ($rank)
		{
			$role = $rank['rank_title'];
		}
		else
		{
			$sql = 'SELECT group_name FROM ' . GROUPS_TABLE . ' WHERE group_id = ' . (int) $member['group_id'];
			$result = $this->db->sql_query($sql);
			$group = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);
			$role = $group ? ucwords(strtolower(str_replace('_', ' ', $group['group_name']))) : '';
		}
		$can_edit = $this->user->data['user_id'] != ANONYMOUS && (int) $this->user->data['user_id'] === $user_id;
		$edit_profile_url = append_sid($this->root_path . 'ucp.' . $this->php_ext, 'i=profile&mode=profile_info');
		$pm_url = append_sid($this->root_path . 'ucp.' . $this->php_ext, 'i=pm&mode=compose&u=' . $user_id);

		$this->template->assign_vars([
			'NIGFORGE_PROFILE_ID' => $user_id,
			'NIGFORGE_PROFILE_USERNAME' => $member['username'],
			'NIGFORGE_PROFILE_COLOUR' => ltrim((string) $member['user_colour'], '#'),
			'NIGFORGE_PROFILE_ROLE' => $role,
			'NIGFORGE_PROFILE_POSTS' => (int) $member['user_posts'],
			'NIGFORGE_PROFILE_JOINED' => $this->user->format_date((int) $member['user_regdate']),
			'NIGFORGE_PROFILE_LAST_ACTIVE' => $member['user_lastvisit'] ? $this->user->format_date((int) $member['user_lastvisit']) : '',
			'NIGFORGE_PROFILE_BIRTHDAY' => $this->format_birthday($member['user_birthday']),
			'NIGFORGE_PROFILE_LOCATION' => htmlspecialchars((string) ($fields['pf_phpbb_location'] ?? ''), ENT_QUOTES, 'UTF-8'),
			'NIGFORGE_PROFILE_OCCUPATION' => htmlspecialchars((string) ($fields['pf_phpbb_occupation'] ?? ''), ENT_QUOTES, 'UTF-8'),
			'NIGFORGE_PROFILE_INTERESTS' => htmlspecialchars((string) ($fields['pf_phpbb_interests'] ?? ''), ENT_QUOTES, 'UTF-8'),
			'NIGFORGE_PROFILE_WEBSITE' => $this->safe_url($fields['pf_phpbb_website'] ?? ''),
			'NIGFORGE_PROFILE_FACEBOOK' => $this->safe_url($fields['pf_phpbb_facebook'] ?? ''),
			'NIGFORGE_PROFILE_TWITTER' => $this->safe_url($fields['pf_phpbb_twitter'] ?? ''),
			'NIGFORGE_PROFILE_YOUTUBE' => $this->safe_url($fields['pf_phpbb_youtube'] ?? ''),
			'NIGFORGE_PROFILE_SIGNATURE' => $signature,
			'NIGFORGE_PROFILE_AVATAR_HTML' => $phpbb_avatar,
			'NIGFORGE_PROFILE_AVATAR_URL' => $avatar_url,
			'NIGFORGE_PROFILE_COVER_URL' => $cover_url,
			'NIGFORGE_PROFILE_AVATAR_X' => (int) $media['avatar_x'],
			'NIGFORGE_PROFILE_AVATAR_Y' => (int) $media['avatar_y'],
			'NIGFORGE_PROFILE_COVER_X' => (int) $media['cover_x'],
			'NIGFORGE_PROFILE_COVER_Y' => (int) $media['cover_y'],
			'NIGFORGE_PROFILE_CAN_EDIT' => $can_edit,
			'NIGFORGE_PROFILE_EDIT_URL' => $edit_profile_url,
			'NIGFORGE_PROFILE_PM_URL' => $pm_url,
			'NIGFORGE_PROFILE_IS_SELF' => $can_edit,
			'NIGFORGE_PROFILE_AVATAR_ENABLED' => (int) $this->config['nigforge_profile_avatar'],
			'NIGFORGE_PROFILE_COVER_ENABLED' => (int) $this->config['nigforge_profile_cover'],
			'NIGFORGE_PROFILE_UPLOAD_MAX' => (int) $this->config['nigforge_media_size'],
			'NIGFORGE_PROFILE_MEDIA_URL' => $this->helper->route('nigforge_toolkit_profile_media'),
			'NIGFORGE_PROFILE_MEDIA_BASE' => generate_board_url() . '/images/nigforge_profiles/',
			'NIGFORGE_PROFILE_ACTIVITY_URL' => $this->helper->route('nigforge_toolkit_profile_activity', ['user_id' => $user_id]),
		]);

		return $this->helper->render('@nigforge_toolkit/profile_view.html', $member['username']);
	}

	public function media()
	{
		if (!\check_form_key('nigforge_profile_media'))
		{
			return $this->error($this->language->lang('FORM_INVALID'), 403);
		}
		$user_id = $this->request->variable('user_id', 0);
		if (!$user_id || $this->user->data['user_id'] == ANONYMOUS || (int) $this->user->data['user_id'] !== (int) $user_id)
		{
			return $this->error($this->language->lang('NOT_AUTHORISED'), 403);
		}
		$type = $this->request->variable('type', '');
		if (!in_array($type, ['avatar', 'cover'], true))
		{
			return $this->error($this->language->lang('GENERAL_ERROR'), 400);
		}
		$config_key = 'nigforge_profile_' . $type;
		if (!(int) $this->config[$config_key])
		{
			return $this->error($this->language->lang('NOT_AUTHORISED'), 403);
		}

		if ($this->request->is_set_post('reposition'))
		{
			$x = max(0, min(100, $this->request->variable($type . '_x', 50)));
			$y = max(0, min(100, $this->request->variable($type . '_y', 50)));
			$sql = 'SELECT user_id FROM ' . $this->media_table() . ' WHERE user_id = ' . (int) $user_id;
			$result = $this->db->sql_query($sql);
			$exists = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);
			$data = [$type . '_x' => $x, $type . '_y' => $y];
			if ($exists)
			{
				$this->db->sql_query('UPDATE ' . $this->media_table() . ' SET ' . $this->db->sql_build_array('UPDATE', $data) . ' WHERE user_id = ' . (int) $user_id);
			}
			else
			{
				$data['user_id'] = (int) $user_id;
				$this->db->sql_query('INSERT INTO ' . $this->media_table() . $this->db->sql_build_array('INSERT', $data));
			}
			return new JsonResponse(['repositioned' => $type, 'x' => $x, 'y' => $y]);
		}

		$file = $this->request->file($type);
		if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']))
		{
			return $this->error('Please choose an image.', 400);
		}
		$max_bytes = max(1, (int) $this->config['nigforge_media_size']) * 1024 * 1024;
		if (!empty($file['size']) && (int) $file['size'] > $max_bytes)
		{
			return $this->error('Image is too large.', 400);
		}
		$image = @getimagesize($file['tmp_name']);
		$allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
		if (!$image || !isset($allowed[$image[2]]))
		{
			return $this->error('Unsupported image type.', 400);
		}
		if ((int) $image[0] > 12000 || (int) $image[1] > 12000 || ((int) $image[0] * (int) $image[1]) > 50000000)
		{
			return $this->error('Image dimensions are too large.', 400);
		}

		$directory = $this->root_path . 'images/nigforge_profiles';
		if (!is_dir($directory) && !mkdir($directory, 0755, true))
		{
			return $this->error('Unable to create media directory.', 500);
		}
		$filename = bin2hex(random_bytes(16)) . '.' . $allowed[$image[2]];
		if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $filename))
		{
			return $this->error('Unable to store image.', 500);
		}

		if ($type === 'avatar')
		{
			$this->sync_native_avatar($user_id, $directory . '/' . $filename);
		}

		$column = $type . '_path';
		$sql = 'SELECT user_id FROM ' . $this->media_table() . ' WHERE user_id = ' . (int) $user_id;
		$result = $this->db->sql_query($sql);
		$exists = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		$data = [$column => $filename];
		if ($exists)
		{
			$this->db->sql_query('UPDATE ' . $this->media_table() . ' SET ' . $this->db->sql_build_array('UPDATE', $data) . ' WHERE user_id = ' . (int) $user_id);
		}
		else
		{
			$data['user_id'] = (int) $user_id;
			$this->db->sql_query('INSERT INTO ' . $this->media_table() . $this->db->sql_build_array('INSERT', $data));
		}
		return new JsonResponse(['path' => $filename, 'type' => $type]);
	}
}
