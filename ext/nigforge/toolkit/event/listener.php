<?php
namespace nigforge\toolkit\event;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class listener implements EventSubscriberInterface
{
	private $config;
	private $template;
	private $user;
	private $auth;
	private $language;
	private $db;
	private $root_path;
	private $php_ext;
	private $table_prefix;
	private $helper;

	public function __construct($config, $template, $user, $auth, $language, $db, $root_path, $php_ext, $table_prefix, $helper)
	{
		$this->config = $config;
		$this->template = $template;
		$this->user = $user;
		$this->auth = $auth;
		$this->language = $language;
		$this->db = $db;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
		$this->table_prefix = $table_prefix;
		$this->helper = $helper;
	}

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
		$extension = 'png';
		$source = $source_path;
		$temp = '';
		if ($image[2] === IMAGETYPE_JPEG)
		{
			$extension = 'jpg';
		}
		else if ($image[2] === IMAGETYPE_GIF)
		{
			$extension = 'gif';
		}
		else if ($image[2] === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp'))
		{
			$temp = tempnam(sys_get_temp_dir(), 'evb-avatar-');
			$temp_image = $temp ? @imagecreatefromwebp($source_path) : false;
			if ($temp_image)
			{
				imagepng($temp_image, $temp);
				imagedestroy($temp_image);
				$source = $temp;
			}
		}
		$native_name = (int) $user_id . '.' . $extension;
		$avatar_path = isset($this->config['avatar_path']) ? trim((string) $this->config['avatar_path'], '/') : 'images/avatars/upload';
		$avatar_salt = isset($this->config['avatar_salt']) ? (string) $this->config['avatar_salt'] : '';
		$directory = $this->root_path . $avatar_path;
		if (!is_dir($directory) && !mkdir($directory, 0755, true))
		{
			if ($temp) @unlink($temp);
			return false;
		}
		$filename = $directory . '/' . $avatar_salt . '_' . $native_name;
		foreach (['png', 'jpg', 'jpeg', 'gif', 'webp'] as $old_extension)
		{
			$old_file = $directory . '/' . $avatar_salt . '_' . $user_id . '.' . $old_extension;
			if ($old_extension !== $extension && is_file($old_file))
			{
				@unlink($old_file);
			}
		}
		if (!@copy($source, $filename))
		{
			if ($temp) @unlink($temp);
			return false;
		}
		if ($temp) @unlink($temp);

		$media_table = $this->table_prefix . 'nigforge_profile_media';
		$sql = 'SELECT avatar_native_backup, avatar_native_type, avatar_native_width, avatar_native_height
			FROM ' . $media_table . ' WHERE user_id = ' . (int) $user_id;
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
				$this->db->sql_query('UPDATE ' . $media_table . ' SET ' . $this->db->sql_build_array('UPDATE', $backup_data) . ' WHERE user_id = ' . (int) $user_id);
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

	static public function getSubscribedEvents()
	{
		return [
			'core.index_modify_page_title' => 'on_index',
			'core.memberlist_view_profile' => 'on_profile',
		];
	}

	public function on_profile($event)
	{
		if (!(int) $this->config['nigforge_profile_enabled'])
		{
			return;
		}
		\add_form_key('nigforge_profile_media');
		$member = $event['member'];
		$user_id = (int) $member['user_id'];
		$sql = 'SELECT * FROM ' . $this->table_prefix . 'nigforge_profile_media WHERE user_id = ' . $user_id;
		$result = $this->db->sql_query($sql);
		$media = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		$media = $media ?: ['avatar_path' => '', 'cover_path' => '', 'avatar_x' => 50, 'avatar_y' => 50, 'cover_x' => 50, 'cover_y' => 50];
		if (!empty($media['avatar_path']))
		{
			$needs_sync = $member['user_avatar_type'] !== 'avatar.driver.upload'
				|| !preg_match('/^' . preg_quote((string) $user_id, '/') . '\.(png|gif|jpe?g|webp)$/i', (string) $member['user_avatar']);
			if ($needs_sync)
			{
				$source = $this->root_path . 'images/nigforge_profiles/' . basename($media['avatar_path']);
				$this->sync_native_avatar($user_id, $source);
			}
		}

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

		$avatar_row = [
			'avatar' => $member['user_avatar'],
			'avatar_type' => $member['user_avatar_type'],
			'avatar_width' => $member['user_avatar_width'],
			'avatar_height' => $member['user_avatar_height'],
		];
		$phpbb_avatar = $avatar_url ? '' : phpbb_get_avatar($avatar_row, 'USER_AVATAR');
		$can_edit = $this->user->data['user_id'] != ANONYMOUS && (int) $this->user->data['user_id'] === $user_id;
		$signature = '';
		if (!empty($member['user_sig']))
		{
			$parse_flags = (!empty($member['user_sig_bbcode_bitfield']) ? OPTION_FLAG_BBCODE : 0) | OPTION_FLAG_SMILIES;
			$signature = generate_text_for_display($member['user_sig'], $member['user_sig_bbcode_uid'], $member['user_sig_bbcode_bitfield'], $parse_flags, true);
		}

		$memberdays = max(1, round((time() - (int) $member['user_regdate']) / 86400));
		$post_count = (int) $member['user_posts'];
		$posts_per_day = round($post_count / $memberdays, 2);

		$active_forum_name = '';
		$active_forum_posts = 0;
		$active_forum_pct = 0;
		$sql = 'SELECT forum_id, COUNT(*) AS post_count FROM ' . POSTS_TABLE . '
			WHERE poster_id = ' . $user_id . ' AND post_visibility = ' . ITEM_APPROVED . '
			GROUP BY forum_id ORDER BY post_count DESC';
		$result = $this->db->sql_query_limit($sql, 1);
		$active_forum = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		if ($active_forum)
		{
			$active_forum_posts = (int) $active_forum['post_count'];
			$sql = 'SELECT forum_name FROM ' . FORUMS_TABLE . ' WHERE forum_id = ' . (int) $active_forum['forum_id'];
			$result = $this->db->sql_query($sql);
			$forum = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);
			$active_forum_name = $forum ? (string) $forum['forum_name'] : '';
			$active_forum_pct = $post_count ? round(($active_forum_posts / $post_count) * 100) : 0;
		}

		$active_topic_name = '';
		$active_topic_posts = 0;
		$active_topic_pct = 0;
		$sql = 'SELECT topic_id, COUNT(*) AS post_count FROM ' . POSTS_TABLE . '
			WHERE poster_id = ' . $user_id . ' AND post_visibility = ' . ITEM_APPROVED . '
			GROUP BY topic_id ORDER BY post_count DESC';
		$result = $this->db->sql_query_limit($sql, 1);
		$active_topic = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		if ($active_topic)
		{
			$active_topic_posts = (int) $active_topic['post_count'];
			$sql = 'SELECT topic_title FROM ' . TOPICS_TABLE . ' WHERE topic_id = ' . (int) $active_topic['topic_id'];
			$result = $this->db->sql_query($sql);
			$topic = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);
			$active_topic_name = $topic ? (string) $topic['topic_title'] : '';
			$active_topic_pct = $post_count ? round(($active_topic_posts / $post_count) * 100) : 0;
		}

		$friend_url = '';
		if ($event['friends_enabled'] && !$can_edit)
		{
			$friend_url = append_sid($this->root_path . 'ucp.' . $this->php_ext, 'i=zebra&mode=friends&add=' . $user_id);
		}
		$search_url = append_sid($this->root_path . 'search.' . $this->php_ext, 'author_id=' . $user_id . '&sr=posts');
		$pm_url = append_sid($this->root_path . 'ucp.' . $this->php_ext, 'i=pm&mode=compose&u=' . $user_id);

		$seen_profile_fields = [];
		foreach (($event['profile_fields']['blockrow'] ?? []) as $field)
		{
			$value = trim((string) $field['PROFILE_FIELD_VALUE']);
			$name = trim((string) $field['PROFILE_FIELD_NAME']);
			if ($value === '' || $name === '' || isset($seen_profile_fields[strtolower($name)]))
			{
				continue;
			}
			$seen_profile_fields[strtolower($name)] = true;
			$this->template->assign_block_vars('nigforge_profile_fields', [
				'NAME' => $name,
				'VALUE' => $value,
				'CONTACT' => (bool) $field['S_PROFILE_CONTACT'],
				'CONTACT_URL' => (string) ($field['PROFILE_FIELD_CONTACT'] ?? ''),
			]);
		}

		$this->template->assign_vars([
			'S_NIGFORGE_PROFILE' => true,
			'NIGFORGE_PROFILE_ID' => $user_id,
			'NIGFORGE_PROFILE_USERNAME' => $member['username'],
			'NIGFORGE_PROFILE_COLOUR' => ltrim((string) $member['user_colour'], '#'),
			'NIGFORGE_PROFILE_ROLE' => $role,
			'NIGFORGE_PROFILE_GROUP' => $role,
			'NIGFORGE_PROFILE_AVATAR_HTML' => $phpbb_avatar,
			'NIGFORGE_PROFILE_AVATAR_URL' => $avatar_url,
			'NIGFORGE_PROFILE_COVER_URL' => $cover_url,
			'NIGFORGE_PROFILE_AVATAR_X' => (int) $media['avatar_x'],
			'NIGFORGE_PROFILE_AVATAR_Y' => (int) $media['avatar_y'],
			'NIGFORGE_PROFILE_COVER_X' => (int) $media['cover_x'],
			'NIGFORGE_PROFILE_COVER_Y' => (int) $media['cover_y'],
			'NIGFORGE_PROFILE_CAN_EDIT' => $can_edit,
			'NIGFORGE_PROFILE_IS_SELF' => $can_edit,
			'NIGFORGE_PROFILE_AVATAR_ENABLED' => (int) $this->config['nigforge_profile_avatar'],
			'NIGFORGE_PROFILE_COVER_ENABLED' => (int) $this->config['nigforge_profile_cover'],
			'NIGFORGE_PROFILE_EDIT_URL' => append_sid($this->root_path . 'ucp.' . $this->php_ext, 'i=profile&mode=profile_info'),
			'NIGFORGE_PROFILE_MEDIA_URL' => $this->helper->route('nigforge_toolkit_profile_media'),
			'NIGFORGE_PROFILE_MEDIA_BASE' => $base_url . 'images/nigforge_profiles/',
			'NIGFORGE_PROFILE_ACTIVITY_URL' => $this->helper->route('nigforge_toolkit_profile_activity', ['user_id' => $user_id]),
			'NIGFORGE_PROFILE_POSTS' => (int) $member['user_posts'],
			'NIGFORGE_PROFILE_JOINED' => $this->user->format_date((int) $member['user_regdate']),
			'NIGFORGE_PROFILE_LAST_ACTIVE' => !empty($member['user_lastvisit']) ? $this->user->format_date((int) $member['user_lastvisit']) : '',
			'NIGFORGE_PROFILE_SIGNATURE' => $signature,
			'NIGFORGE_PROFILE_POSTS_PER_DAY' => number_format($posts_per_day, 2),
			'NIGFORGE_PROFILE_POSTS_PCT' => $post_count ? round(($post_count / max(1, (int) $this->config['num_posts'])) * 100) : 0,
			'NIGFORGE_PROFILE_WARNINGS' => (int) ($member['user_warnings'] ?? 0),
			'NIGFORGE_PROFILE_ACTIVE_FORUM' => $active_forum_name,
			'NIGFORGE_PROFILE_ACTIVE_FORUM_POSTS' => $active_forum_posts,
			'NIGFORGE_PROFILE_ACTIVE_FORUM_PCT' => $active_forum_pct,
			'NIGFORGE_PROFILE_ACTIVE_TOPIC' => $active_topic_name,
			'NIGFORGE_PROFILE_ACTIVE_TOPIC_POSTS' => $active_topic_posts,
			'NIGFORGE_PROFILE_ACTIVE_TOPIC_PCT' => $active_topic_pct,
			'NIGFORGE_PROFILE_SEARCH_URL' => $search_url,
			'NIGFORGE_PROFILE_PM_URL' => $pm_url,
			'NIGFORGE_PROFILE_FRIEND_URL' => $friend_url,
			'NIGFORGE_PROFILE_IS_FRIEND' => (bool) $event['friend'],
		]);
	}

	public function on_index($event)
	{
		$this->language->add_lang('chat', 'nigforge/toolkit');
		\add_form_key('nigforge_chat');
		$enabled = (int) $this->config['nigforge_chat_enabled'];
		$guest = $this->user->data['user_id'] == ANONYMOUS;
		$channels = [['id' => 'general', 'name' => 'General']];
		if (!$guest)
		{
			if ($this->auth->acl_get('a_') || $this->group_member(['administrators', 'admin'])) $channels[] = ['id' => 'administrators', 'name' => 'Administrators'];
			if ($this->auth->acl_get('m_') || $this->group_member(['global moderators', 'moderators'])) $channels[] = ['id' => 'moderators', 'name' => 'Global moderators'];
			if ($this->group_member(['vip'])) $channels[] = ['id' => 'vip', 'name' => 'VIP'];
			$channels[] = ['id' => 'registered', 'name' => 'Registered users'];
		}
		else if (!(int) $this->config['nigforge_chat_guests'])
		{
			$channels = [];
		}
		$moderator = !$guest && ($this->auth->acl_get('m_nigforge_chat_moderate') || $this->auth->acl_get('m_') || $this->auth->acl_get('a_'));
		$this->template->assign_vars([
			'NIGFORGE_CHAT_ENABLED' => $enabled,
			'NIGFORGE_CHAT_CHANNELS' => htmlspecialchars(json_encode($channels), ENT_QUOTES, 'UTF-8'),
			'NIGFORGE_CHAT_REFRESH' => (int) $this->config['nigforge_chat_refresh'],
			'NIGFORGE_CHAT_MODERATOR' => $moderator,
			'NIGFORGE_CHAT_LOGGED_IN' => !$guest,
			'NIGFORGE_CHAT_USERNAME_COLOUR' => $guest ? '' : (string) $this->user->data['user_colour'],
			'NIGFORGE_CHAT_FETCH_URL' => append_sid($this->root_path . 'app.' . $this->php_ext . '/nigforge/chat/fetch'),
			'NIGFORGE_CHAT_POST_URL' => append_sid($this->root_path . 'app.' . $this->php_ext . '/nigforge/chat/post'),
			'NIGFORGE_CHAT_DELETE_URL' => append_sid($this->root_path . 'app.' . $this->php_ext . '/nigforge/chat/delete'),
			'NIGFORGE_CHAT_CLEAR_URL' => append_sid($this->root_path . 'app.' . $this->php_ext . '/nigforge/chat/clear'),
		]);
		$this->assign_index_widgets();
	}

	private function assign_index_widgets()
	{
		$items = max(1, min(50, (int) $this->config['nigforge_widgets_items']));
		$stats_enabled = (int) $this->config['nigforge_widgets_stats'];
		$top_enabled = (int) $this->config['nigforge_widgets_top'];
		$posts_enabled = (int) $this->config['nigforge_widgets_posts'];
		$topics_enabled = (int) $this->config['nigforge_widgets_topics'];
		$this->template->assign_vars([
			'NIGFORGE_WIDGETS_STATS' => $stats_enabled,
			'NIGFORGE_WIDGETS_TOP' => $top_enabled,
			'NIGFORGE_WIDGETS_POSTS' => $posts_enabled,
			'NIGFORGE_WIDGETS_TOPICS' => $topics_enabled,
		]);
		if (!$stats_enabled && !$top_enabled && !$posts_enabled && !$topics_enabled)
		{
			return;
		}

		if ($stats_enabled)
		{
			$counts = [
				'members' => $this->db_fetch_count('SELECT COUNT(*) AS total FROM ' . USERS_TABLE . ' WHERE user_type <> ' . USER_IGNORE),
				'topics' => $this->db_fetch_count('SELECT COUNT(*) AS total FROM ' . TOPICS_TABLE),
				'posts' => $this->db_fetch_count('SELECT COUNT(*) AS total FROM ' . POSTS_TABLE),
			];
			$sql = 'SELECT user_id, username, user_colour FROM ' . USERS_TABLE . ' WHERE user_type <> ' . USER_IGNORE . ' ORDER BY user_regdate DESC';
			$result = $this->db->sql_query_limit($sql, 1);
			$newest = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);
			$this->template->assign_vars([
				'NIGFORGE_STATS_MEMBERS' => $counts['members'],
				'NIGFORGE_STATS_TOPICS' => $counts['topics'],
				'NIGFORGE_STATS_POSTS' => $counts['posts'],
				'NIGFORGE_STATS_NEWEST_NAME' => $newest ? $newest['username'] : '',
				'NIGFORGE_STATS_NEWEST_COLOUR' => $newest ? ltrim((string) $newest['user_colour'], '#') : '',
			]);
		}

		if ($top_enabled)
		{
			$views = $this->topic_rows('ORDER BY topic_views DESC', $items);
			$replies = $this->topic_rows('ORDER BY topic_posts_approved DESC', $items);
			$this->assign_topic_blocks('NIGFORGE_TOP_VIEWS', $views);
			$this->assign_topic_blocks('NIGFORGE_TOP_REPLIED', $replies);

			$sql = 'SELECT user_id, username, user_colour, user_posts FROM ' . USERS_TABLE . '
				WHERE user_type <> ' . USER_IGNORE . ' AND user_posts > 0 ORDER BY user_posts DESC';
			$result = $this->db->sql_query_limit($sql, $items);
			$rank = 1;
			while ($row = $this->db->sql_fetchrow($result))
			{
				$this->template->assign_block_vars('NIGFORGE_TOP_LEADERBOARD', [
					'RANK' => $rank++,
					'USER_ID' => (int) $row['user_id'],
					'NAME' => (string) $row['username'],
					'COLOUR' => ltrim((string) $row['user_colour'], '#'),
					'COUNT' => (int) $row['user_posts'],
				]);
			}
			$this->db->sql_freeresult($result);
		}

		if ($posts_enabled)
		{
			$sql = 'SELECT p.post_id, p.topic_id, p.post_time, p.post_subject, p.post_text, p.bbcode_uid, p.bbcode_bitfield,
				p.enable_smilies, p.enable_bbcode, p.enable_magic_url, t.topic_title,
				t.topic_first_post_id, u.username, u.user_avatar, u.user_avatar_type, u.user_avatar_width, u.user_avatar_height, u.user_colour,
				pm.avatar_path
				FROM ' . POSTS_TABLE . ' p
				JOIN ' . TOPICS_TABLE . ' t ON t.topic_id = p.topic_id
				LEFT JOIN ' . USERS_TABLE . ' u ON u.user_id = p.poster_id
				LEFT JOIN ' . $this->table_prefix . 'nigforge_profile_media pm ON pm.user_id = p.poster_id
				WHERE p.post_visibility = ' . ITEM_APPROVED . ' ORDER BY p.post_time DESC';
			$result = $this->db->sql_query_limit($sql, $items);
			while ($row = $this->db->sql_fetchrow($result))
			{
				$title = (string) ($row['post_subject'] ?: $row['topic_title']);
				$preview = $this->post_preview($row['post_text'], $row['bbcode_uid'], $row['bbcode_bitfield'], $row['enable_smilies'], $row['enable_bbcode'], $row['enable_magic_url']);
				$avatar_row = [
					'avatar' => $row['user_avatar'],
					'avatar_type' => $row['user_avatar_type'],
					'avatar_width' => $row['user_avatar_width'],
					'avatar_height' => $row['user_avatar_height'],
				];
				$avatar_html = phpbb_get_avatar($avatar_row, 'USER_AVATAR');
				$custom_avatar = !empty($row['avatar_path'])
					? generate_board_url() . '/images/nigforge_profiles/' . rawurlencode(basename($row['avatar_path']))
					: '';
				$is_reply = (int) $row['post_id'] !== (int) $row['topic_first_post_id'];
				$reply_context = $is_reply
					? 'Re: ' . censor_text((string) $row['topic_title'])
					: '';
				$this->template->assign_block_vars('NIGFORGE_LAST_POSTS', [
					'TITLE' => truncate_string(censor_text($title), 42),
					'PREVIEW' => $preview,
					'REPLY_CONTEXT' => truncate_string($reply_context, 46),
					'IS_REPLY' => $is_reply,
					'NAME' => (string) $row['username'],
					'COLOUR' => ltrim((string) $row['user_colour'], '#'),
					'TIME' => $this->user->format_date((int) $row['post_time']),
					'URL' => append_sid($this->root_path . 'viewtopic.' . $this->php_ext, 'p=' . (int) $row['post_id'] . '#p' . (int) $row['post_id']),
					'AVATAR_TYPE' => (string) $row['user_avatar'],
					'AVATAR' => (string) $row['user_avatar'],
					'INITIAL' => mb_strtoupper(mb_substr((string) $row['username'], 0, 1, 'UTF-8'), 'UTF-8'),
					'AVATAR_HTML' => $avatar_html,
					'AVATAR_URL' => $custom_avatar,
				]);
			}
			$this->db->sql_freeresult($result);
		}

		if ($topics_enabled)
		{
			$sql = 'SELECT t.topic_id, t.topic_title, t.topic_time, t.topic_posts_approved,
				t.topic_first_poster_name, t.topic_first_poster_colour,
				u.user_avatar, u.user_avatar_type, u.user_avatar_width, u.user_avatar_height,
				pm.avatar_path
				FROM ' . TOPICS_TABLE . ' t
				LEFT JOIN ' . USERS_TABLE . ' u ON u.user_id = t.topic_poster
				LEFT JOIN ' . $this->table_prefix . 'nigforge_profile_media pm ON pm.user_id = t.topic_poster
				WHERE t.topic_visibility = ' . ITEM_APPROVED . ' ORDER BY t.topic_time DESC';
			$result = $this->db->sql_query_limit($sql, $items);
			while ($row = $this->db->sql_fetchrow($result))
			{
				$avatar_row = [
					'avatar' => $row['user_avatar'],
					'avatar_type' => $row['user_avatar_type'],
					'avatar_width' => $row['user_avatar_width'],
					'avatar_height' => $row['user_avatar_height'],
				];
				$avatar_html = phpbb_get_avatar($avatar_row, 'USER_AVATAR');
				$custom_avatar = !empty($row['avatar_path'])
					? generate_board_url() . '/images/nigforge_profiles/' . rawurlencode(basename($row['avatar_path']))
					: '';
				$this->template->assign_block_vars('NIGFORGE_LAST_TOPICS', [
					'TITLE' => truncate_string(censor_text((string) $row['topic_title']), 42),
					'NAME' => (string) $row['topic_first_poster_name'],
					'COLOUR' => ltrim((string) $row['topic_first_poster_colour'], '#'),
					'REPLIES' => max(0, (int) $row['topic_posts_approved'] - 1),
					'TIME' => $this->user->format_date((int) $row['topic_time']),
					'URL' => append_sid($this->root_path . 'viewtopic.' . $this->php_ext, 't=' . (int) $row['topic_id']),
					'INITIAL' => mb_strtoupper(mb_substr((string) $row['topic_first_poster_name'], 0, 1, 'UTF-8'), 'UTF-8'),
					'AVATAR_HTML' => $avatar_html,
					'AVATAR_URL' => $custom_avatar,
				]);
			}
			$this->db->sql_freeresult($result);
		}
	}

	private function post_preview($text, $uid, $bitfield, $smilies, $bbcode, $magic_url)
	{
		$parse_flags = 0;
		if ((int) $bbcode) $parse_flags |= OPTION_FLAG_BBCODE;
		if ((int) $smilies) $parse_flags |= OPTION_FLAG_SMILIES;
		if ((int) $magic_url) $parse_flags |= OPTION_FLAG_LINKS;
		$html = generate_text_for_display((string) $text, (string) $uid, (string) $bitfield, $parse_flags, true);
		$html = strip_tags($html);
		$html = preg_replace('/\s+/', ' ', trim(html_entity_decode($html, ENT_QUOTES, 'UTF-8')));
		if (mb_strlen($html) > 72)
		{
			$html = mb_substr($html, 0, 72) . '…';
		}
		return $html;
	}

	private function db_fetch_count($sql)
	{
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		return (int) ($row['total'] ?? 0);
	}

	private function topic_rows($order, $limit)
	{
		$sql = 'SELECT t.topic_id, t.topic_title, t.topic_views, t.topic_posts_approved,
				p.post_text, p.bbcode_uid, p.bbcode_bitfield, p.enable_smilies, p.enable_bbcode, p.enable_magic_url
			FROM ' . TOPICS_TABLE . ' t
			JOIN ' . POSTS_TABLE . ' p ON p.post_id = t.topic_first_post_id
			WHERE t.topic_visibility = ' . ITEM_APPROVED . ' ' . str_replace('topic_', 't.topic_', $order);
		$result = $this->db->sql_query_limit($sql, $limit);
		$rows = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$rows[] = $row;
		}
		$this->db->sql_freeresult($result);
		return $rows;
	}

	private function assign_topic_blocks($block, $rows)
	{
		$rank = 1;
		foreach ($rows as $row)
		{
			$this->template->assign_block_vars($block, [
				'RANK' => $rank++,
				'TITLE' => truncate_string(censor_text((string) $row['topic_title']), 38),
				'PREVIEW' => $this->post_preview($row['post_text'], $row['bbcode_uid'], $row['bbcode_bitfield'], $row['enable_smilies'], $row['enable_bbcode'], $row['enable_magic_url']),
				'COUNT' => (int) (($block === 'NIGFORGE_TOP_VIEWS') ? $row['topic_views'] : max(0, (int) $row['topic_posts_approved'] - 1)),
				'URL' => append_sid($this->root_path . 'viewtopic.' . $this->php_ext, 't=' . (int) $row['topic_id']),
			]);
		}
	}

	private function group_member($needles)
	{
		$sql = 'SELECT g.group_name FROM ' . USER_GROUP_TABLE . ' ug JOIN ' . GROUPS_TABLE . ' g ON g.group_id = ug.group_id
			WHERE ug.user_id = ' . (int) $this->user->data['user_id'] . ' AND ug.user_pending = 0';
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			foreach ($needles as $needle)
			{
				if (strpos(strtolower((string) $row['group_name']), $needle) !== false) return true;
			}
		}
		return false;
	}
}
