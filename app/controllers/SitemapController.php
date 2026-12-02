<?php

namespace app\controllers;
use ishop\App;

class SitemapController extends AppController {

    public function indexAction(){
		
		$categories = \R::getAll("SELECT DISTINCT c.id,c.name,c.parent_id,ua.sef AS alias FROM category c
            JOIN url_alias ua ON ua.urlid=c.id AND ua.view='Category' AND ua.sef=c.alias
            WHERE c.hide='show' ORDER BY c.name");
        $sm_category = [];
        $categoryChildren = [];
        foreach ($categories as $category) {
            if ((int)$category['parent_id'] === 0) $sm_category[] = $category;
            else $categoryChildren[(int)$category['parent_id']][] = $category;
        }
		$sm_atgroup = \R::getAll("SELECT title, url_params FROM attribute_group WHERE url_params IN ('tiposize','marka','protect','diameter','disk')");
					
		$this->setMeta('Карта сайта', 'Карта сайта techtires.ru');
		$this->set(compact('sm_category', 'sm_atgroup', 'categoryChildren'));
    }
}
