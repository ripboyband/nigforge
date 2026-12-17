<?php
namespace nigforge\toolkit\controller;

use Symfony\Component\HttpFoundation\JsonResponse;

class chat
{
	private $config;
	private $db;
	private $request;
	private $template;
	private $user;
	private $auth;
	private $language;
	private $dispatcher;
	private $root_path;
	private $php_ext;
	private $table_prefix;

	public function __construct($config, $db, $request, $template, $user, $auth, $language, $dispatcher, $root_path, $php_ext, $table_prefix)
	{
		$this->config = $config;
		$this->db = $db;
		$this->request = $request;
		$this->template = $template;
		$this->user = $user;
		$this->auth = $auth;
		$this->language = $language;
		$this->dispatcher = $dispatcher;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
		$this->table_prefix = $table_prefix;
	}

	private function messages_table() { return $this->table_prefix . 'nigforge_chat_messages'; }
	private function mentions_table() { return $this->table_prefix . 'nigforge_chat_mentions'; }

	private function error($message, $status = 400)
	{
		return new JsonResponse(['error' => $message], $status);
	}

	private function allowed_channel($channel)
	{
		if (!preg_match('/^(general|administrators|moderators|vip|registered)$/', $channel))
		{
			return false;
		}
		if ($channel === 'general')
		{
			return $this->user->data['user_id'] != ANONYMOUS || (int) $this->config['nigforge_chat_guests'] === 1;
		}
		if ($this->user->data['user_id'] == ANONYMOUS)
		{
			return false;
		}
		if ($channel === 'registered')
		{
			return $this->auth->acl_get('u_nigforge_chat_view');
		}
		if ($channel === 'administrators')
		{
			return $this->auth->acl_get('a_') || $this->group_member(['administrators', 'admin']);
		}
		if ($channel === 'moderators')
		{
			return $this->auth->acl_get('m_') || $this->group_member(['global moderators', 'moderators']);
		}
		return $this->group_member(['vip']);
	}

	private function group_member($needles)
	{
		$sql = 'SELECT g.group_name FROM ' . USER_GROUP_TABLE . ' ug
			JOIN ' . GROUPS_TABLE . ' g ON g.group_id = ug.group_id
			WHERE ug.user_id = ' . (int) $this->user->data['user_id'] . ' AND ug.user_pending = 0';
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$name = strtolower((string) $row['group_name']);
			foreach ($needles as $needle)
			{
				if (strpos($name, $needle) !== false)
				{
					$this->db->sql_freeresult($result);
					return true;
				}
			}
		}
		$this->db->sql_freeresult($result);
		return false;
	}

	private function csrf_ok()
	{
		return \check_form_key('nigforge_chat');
	}

	private function encode_supplementary_unicode($text)
	{
		return preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', function ($match)
		{
			return '&#' . mb_ord($match[0], 'UTF-8') . ';';
		}, $text);
	}

	private function decode_supplementary_unicode($text)
	{
		return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	public function fetch()
	{
		$channel = $this->request->variable('channel', 'general');
		$since = $this->request->variable('since_id', 0);
		if (!$this->allowed_channel($channel))
		{
			return $this->error($this->language->lang('NIGFORGE_CHAT_FORBIDDEN'), 403);
		}
		if (!(int) $this->config['nigforge_chat_enabled'])
		{
			return $this->error($this->language->lang('NIGFORGE_CHAT_DISABLED'), 403);
		}
		if ($this->user->data['user_id'] != ANONYMOUS && !$this->auth->acl_get('u_nigforge_chat_view'))
		{
			return $this->error($this->language->lang('NIGFORGE_CHAT_FORBIDDEN'), 403);
		}
		$sql = 'SELECT m.id, m.channel, m.user_id, m.username, m.message, m.message_time, m.deleted,
				u.user_avatar, u.user_avatar_type, u.user_avatar_width, u.user_avatar_height, u.user_colour,
				pm.avatar_path
			FROM ' . $this->messages_table() . ' m
			LEFT JOIN ' . USERS_TABLE . ' u ON u.user_id = m.user_id
			LEFT JOIN ' . $this->table_prefix . 'nigforge_profile_media pm ON pm.user_id = m.user_id
			WHERE m.channel = \'' . $this->db->sql_escape($channel) . '\' AND m.deleted = 0';
		if ($since > 0)
		{
			$sql .= ' AND m.id > ' . (int) $since;
		}
		$sql .= ' ORDER BY m.id DESC';
		if ($since <= 0)
		{
			$sql .= ' LIMIT ' . max(1, min(500, (int) $this->config['nigforge_chat_load']));
		}
		$result = $this->db->sql_query($sql);
		$messages = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$avatar_html = '';
			if (empty($row['avatar_path']) && !empty($row['user_avatar']))
			{
				$avatar_html = phpbb_get_avatar([
					'avatar' => $row['user_avatar'],
					'avatar_type' => $row['user_avatar_type'],
					'avatar_width' => $row['user_avatar_width'],
					'avatar_height' => $row['user_avatar_height'],
				], 'USER_AVATAR');
			}
			$messages[] = [
				'id' => (int) $row['id'],
				'user_id' => (int) $row['user_id'],
				'username' => (string) $row['username'],
				'message' => $this->decode_supplementary_unicode((string) $row['message']),
				'time' => (int) $row['message_time'],
				'colour' => (string) $row['user_colour'],
				'avatar' => (string) $row['user_avatar'],
				'avatar_type' => (string) $row['user_avatar_type'],
				'avatar_url' => !empty($row['avatar_path'])
					? generate_board_url() . '/images/nigforge_profiles/' . rawurlencode(basename($row['avatar_path']))
					: '',
				'avatar_html' => $avatar_html,
			];
		}
		$this->db->sql_freeresult($result);
		return new JsonResponse(['messages' => array_reverse($messages), 'csrf' => $this->request->variable('csrf', '')]);
	}

	public function post()
	{
		if (!$this->csrf_ok()) return $this->error($this->language->lang('FORM_INVALID'), 403);
		$channel = $this->request->variable('channel', 'general');
		if (!$this->allowed_channel($channel) || !$this->auth->acl_get('u_nigforge_chat_post') || $this->user->data['user_id'] == ANONYMOUS)
		{
			return $this->error($this->language->lang('NIGFORGE_CHAT_FORBIDDEN'), 403);
		}
		$message = trim(html_entity_decode(strip_tags($this->request->variable('message', '', true)), ENT_QUOTES, 'UTF-8'));
		$message = preg_replace('/\[.*?\]/', '', $message);
		if ($message === '' || mb_strlen($message) > 500)
		{
			return $this->error($this->language->lang('NIGFORGE_CHAT_LENGTH'));
		}
		$stored_message = $this->encode_supplementary_unicode($message);
		$moderator = $this->auth->acl_get('m_nigforge_chat_moderate') || $this->auth->acl_get('m_') || $this->auth->acl_get('a_');
		$flood = (int) $this->config['nigforge_chat_flood'];
		if (!$moderator && $flood > 0)
		{
			$sql = 'SELECT message_time FROM ' . $this->messages_table() . ' WHERE user_id = ' . (int) $this->user->data['user_id'] . ' AND deleted = 0 ORDER BY id DESC';
			$result = $this->db->sql_query_limit($sql, 1);
			$last = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);
			if ($last && time() - (int) $last['message_time'] < $flood)
			{
				return $this->error($this->language->lang('NIGFORGE_CHAT_THROTTLLED'), 429);
			}
		}
		$time = time();
		$data = ['channel' => (string) $channel, 'user_id' => (int) $this->user->data['user_id'], 'username' => (string) $this->user->data['username'], 'message' => $stored_message, 'message_time' => $time, 'deleted' => 0];
		$this->db->sql_query('INSERT INTO ' . $this->messages_table() . $this->db->sql_build_array('INSERT', $data));
		$id = $this->db->sql_nextid();
		preg_match_all('/@([^\s@]{2,80})/', $message, $matches);
		foreach (array_unique($matches[1]) as $name)
		{
			$clean_name = function_exists('phpbb_clean_username')
				? phpbb_clean_username($name)
				: strtolower(str_replace(' ', '-', $name));
			$sql = 'SELECT user_id FROM ' . USERS_TABLE . ' WHERE username_clean = \'' . $this->db->sql_escape($clean_name) . '\'';
			$result = $this->db->sql_query_limit($sql, 1);
			$user = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);
			if ($user)
			{
				$this->db->sql_query('INSERT INTO ' . $this->mentions_table() . $this->db->sql_build_array('INSERT', ['message_id' => $id, 'user_id' => (int) $user['user_id']]));
			}
		}
		$avatar_url = '';
		$sql = 'SELECT pm.avatar_path FROM ' . $this->table_prefix . 'nigforge_profile_media pm WHERE pm.user_id = ' . (int) $this->user->data['user_id'];
		$result = $this->db->sql_query($sql);
		$media = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		if ($media && !empty($media['avatar_path']))
		{
			$avatar_url = generate_board_url() . '/images/nigforge_profiles/' . rawurlencode(basename($media['avatar_path']));
		}
		return new JsonResponse([
			'id' => $id,
			'channel' => $channel,
			'username' => $this->user->data['username'],
			'message' => $message,
			'time' => $time,
			'colour' => (string) $this->user->data['user_colour'],
			'avatar' => '',
			'avatar_url' => $avatar_url,
		]);
	}

	public function delete()
	{
		if (!$this->csrf_ok()) return $this->error($this->language->lang('FORM_INVALID'), 403);
		if (!$this->auth->acl_get('m_nigforge_chat_moderate') && !$this->auth->acl_get('m_') && !$this->auth->acl_get('a_')) return $this->error($this->language->lang('NIGFORGE_CHAT_FORBIDDEN'), 403);
		$id = $this->request->variable('id', 0);
		$this->db->sql_query('UPDATE ' . $this->messages_table() . ' SET deleted = 1 WHERE id = ' . (int) $id);
		return new JsonResponse(['deleted' => (int) $id]);
	}

	public function clear()
	{
		if (!$this->csrf_ok()) return $this->error($this->language->lang('FORM_INVALID'), 403);
		if (!$this->auth->acl_get('m_nigforge_chat_moderate') && !$this->auth->acl_get('m_') && !$this->auth->acl_get('a_')) return $this->error($this->language->lang('NIGFORGE_CHAT_FORBIDDEN'), 403);
		$channel = $this->request->variable('channel', 'general');
		$this->db->sql_query('UPDATE ' . $this->messages_table() . ' SET deleted = 1 WHERE channel = \'' . $this->db->sql_escape($channel) . '\'');
		return new JsonResponse(['cleared' => $channel]);
	}
}
