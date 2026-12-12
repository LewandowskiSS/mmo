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

        $viewerId = (int) ($this->session->get('character_id') ?? 0);
        $isAdmin  = $viewerId > 0 && ChatService::isAdmin($viewerId);

        foreach ($messages as &$m) {
            $lastId = max($lastId, (int) $m['id']);
            $m['can_delete'] = $isAdmin || ((int) ($m['character_id'] ?? 0) === $viewerId && $viewerId > 0);
        }
        unset($m);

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

    // ---------- Карточка предмета ----------

    public function itemCard(int $id)
    {
        $characterId = (int) $this->session->get('character_id');

        $card = ChatService::itemCard($id, $characterId > 0 ? $characterId : 0);
        if ($card === null) {
            return $this->response->setStatusCode(404)->setJSON([
                'success' => false,
                'message' => 'Предмет не найден',
            ]);
        }

        return $this->response->setJSON([
            'success' => true,
            'card'    => $card,
        ]);
    }

    // ---------- Карточка игрока ----------

    public function playerCard(int $id)
    {
        $viewerId   = (int) $this->session->get('character_id');
        $character  = ChatService::playerCard($id, $viewerId > 0 ? $viewerId : 0);

        if ($character === null) {
            return $this->response->setStatusCode(404)->setJSON([
                'success' => false,
                'message' => 'Игрок не найден',
            ]);
        }

        return $this->response->setJSON([
            'success' => true,
            'player'  => $character,
        ]);
    }

    // ---------- Жалоба на сообщение ----------

    public function report()
    {
        $reporterId = (int) $this->session->get('character_id');
        if ($reporterId <= 0) {
            return $this->response->setStatusCode(401)->setJSON([
                'success' => false,
                'message' => 'Авторизуйтесь.',
            ]);
        }

        $messageId = (int) $this->request->getPost('message_id');
        $reason    = (string) ($this->request->getPost('reason') ?: 'other');

        try {
            $res = ChatService::reportMessage($reporterId, $messageId, $reason);
        } catch (\Exception $e) {
            return $this->response->setStatusCode(422)->setJSON([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        }

        return $this->response->setJSON([
            'success' => true,
            'message' => $res['message'],
        ]);
    }

    // ---------- Удаление сообщения ----------

    public function deleteMessage(int $id)
    {
        $actorId = (int) $this->session->get('character_id');
        if ($actorId <= 0) {
            return $this->response->setStatusCode(401)->setJSON([
                'success' => false,
                'message' => 'Авторизуйтесь.',
            ]);
        }

        try {
            $res = ChatService::deleteMessage($actorId, $id);
        } catch (\Exception $e) {
            return $this->response->setStatusCode(422)->setJSON([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        }

        return $this->response->setJSON([
            'success' => true,
            'message' => $res['message'],
            'message_id' => $res['message_id'],
            'channel' => $res['channel'],
        ]);
    }
}
