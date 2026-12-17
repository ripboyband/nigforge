<?php
namespace nigforge\toolkit\acp;

class toolkit_info
{
	public function module()
	{
		return [
			'filename' => '\nigforge\toolkit\acp\toolkit_module',
			'title' => 'Nigforge Toolkit',
			'modes' => [
				'settings' => ['title' => 'Nigforge Toolkit', 'auth' => 'ext_nigforge/toolkit && acl_a_board', 'cat' => ['ACP_NIGFORGE_TOOLKIT']],
			],
		];
	}
}
