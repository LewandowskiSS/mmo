<?php

namespace App\Controllers;

use App\Libraries\ChatService;

class ChatController extends BaseController
{
    public function messages()
    {
        $channel = (string) ($this->request->getGet('channel') ?: 'global');
        $afterId = (int) $this->request->getGet('after_id');

        $this->response->setHeader('Cache-Control', 'no-store, max-age=0');

        if (! ChatService::isValidChannel($channel)) {
            return $this->response->setStatusCode(400)->setJSON([
                'success' => false,
                'message' => 'Неверный канал.',
            ]);
        }

        $messages = ChatService::getMessages($channel, $afterId);
        $lastId   = 0;
        foreach ($messages as $m) {
            $lastId = max($lastId, (int) $m['id']);
        }

        return $this->response->setJSON([
            'success'  => true,
            'channel'  => $channel,
            'messages' => $messages,
            'last_id'  => $lastId,
        ]);
    }

    public function send()
    {
        $characterId = (int) $this->session->get('character_id');
        if ($characterId <= 0) {
            return $this->response->setStatusCode(401)->setJSON([
                'success' => false,
                'message' => 'Авторизуйтесь, чтобы писать в чат.',
            ]);
        }

        $channel = (string) ($this->request->getPost('channel') ?: 'global');
        $message = (string) $this->request->getPost('message');

        try {
            $dto = ChatService::sendMessage($characterId, $channel, $message);
        } catch (\Exception $e) {
            return $this->response->setStatusCode(422)->setJSON([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        }

        return $this->response->setJSON([
            'success' => true,
            'data'    => $dto,
        ]);
    }

    public function myItems()
    {
        $characterId = (int) $this->session->get('character_id');
        if ($characterId <= 0) {
            return $this->response->setStatusCode(401)->setJSON([
                'success' => false,
                'items'   => [],
            ]);
        }

        return $this->response->setJSON([
            'success' => true,
            'items'   => ChatService::myItems($characterId),
        ]);
    }
}
