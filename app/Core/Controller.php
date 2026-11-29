<?php
namespace Core;

class Controller
{
    public $title = '';
    protected $layout = 'default';

    protected function render($view, $data = [])
    {
        return new Page($this->layout, $this->title, $view, $data);
    }

    /**
     * 404 / error page. Usage: return $this->error(404);
     */
    protected function error(int $code = 404)
    {
        if (!headers_sent()) {
            http_response_code($code);
        }
        if ($code === 404) {
            $this->title = 'Страница не найдена | SweetLolly';
            return $this->render('error/notFound');
        }
        $this->title = 'Ошибка ' . $code . ' | SweetLolly';
        return $this->render('error/notFound');
    }
}
