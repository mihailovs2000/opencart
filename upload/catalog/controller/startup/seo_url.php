<?php
class ControllerStartupSeoUrl extends Controller {
	private $languages = array();
	private $language_url_prefixes = array();

	public function index() {
		// Add rewrite to url class
		if ($this->config->get('config_seo_url')) {
			$this->load->model('localisation/language');

			$this->languages = $this->model_localisation_language->getLanguages();
			$this->language_url_prefixes = $this->config->get('config_language_url_prefixes');

			if (!$this->language_url_prefixes) {
				$this->language_url_prefixes = $this->model_localisation_language->getUrlPrefixes($this->languages);
			}

			$this->url->addRewrite($this);
		}

		// Decode URL
		if (isset($this->request->get['_route_'])) {
			$parts = explode('/', $this->request->get['_route_']);

			// remove any empty arrays from trailing
			if (utf8_strlen(end($parts)) == 0) {
				array_pop($parts);
			}

			foreach ($parts as $part) {
				$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "seo_url WHERE keyword = '" . $this->db->escape($part) . "' AND store_id = '" . (int)$this->config->get('config_store_id') . "' AND language_id = '" . (int)$this->config->get('config_language_id') . "'");

				if ($query->num_rows) {
					$url = explode('=', $query->row['query']);

					if ($url[0] == 'product_id') {
						$this->request->get['product_id'] = $url[1];
					}

					if ($url[0] == 'category_id') {
						if (!isset($this->request->get['path'])) {
							$this->request->get['path'] = $url[1];
						} else {
							$this->request->get['path'] .= '_' . $url[1];
						}
					}

					if ($url[0] == 'manufacturer_id') {
						$this->request->get['manufacturer_id'] = $url[1];
					}

					if ($url[0] == 'information_id') {
						$this->request->get['information_id'] = $url[1];
					}

					if ($query->row['query'] && $url[0] != 'information_id' && $url[0] != 'manufacturer_id' && $url[0] != 'category_id' && $url[0] != 'product_id') {
						$this->request->get['route'] = $query->row['query'];
					}
				} else {
					$this->request->get['route'] = 'error/not_found';

					break;
				}
			}

			if (!isset($this->request->get['route'])) {
				if (isset($this->request->get['product_id'])) {
					$this->request->get['route'] = 'product/product';
				} elseif (isset($this->request->get['path'])) {
					$this->request->get['route'] = 'product/category';
				} elseif (isset($this->request->get['manufacturer_id'])) {
					$this->request->get['route'] = 'product/manufacturer/info';
				} elseif (isset($this->request->get['information_id'])) {
					$this->request->get['route'] = 'information/information';
				}
			}
		} elseif ($this->config->get('config_seo_url') && in_array($this->request->server['REQUEST_METHOD'], array('GET', 'HEAD'))) {
			$this->redirectRouteUrl();
		}
	}

	private function redirectRouteUrl() {
		if (!isset($this->request->get['route'])) {
			return;
		}

		$route = $this->request->get['route'];
		$language_id = (int)$this->config->get('config_language_id');

		if (!$this->getSeoKeyword($route, $language_id)) {
			return;
		}

		$url_data = $this->request->get;

		unset($url_data['_route_'], $url_data['route'], $url_data['_language'], $url_data['tracking']);

		$url = $this->url->link($route, $url_data, $this->request->server['HTTPS']);
		$path = parse_url(str_replace('&amp;', '&', $url), PHP_URL_PATH);

		if ($path && substr($path, -10) != '/index.php') {
			$this->response->redirect($url, 301);
		}
	}

	public function rewrite($link) {
		$url_info = parse_url(str_replace('&amp;', '&', $link));

		$url = '';

		$data = array();

		parse_str($url_info['query'], $data);

		$language_code = $this->config->get('config_language_url_code') ? $this->config->get('config_language_url_code') : $this->config->get('config_language');

		if (isset($data['_language']) && isset($this->languages[$data['_language']])) {
			$language_code = $data['_language'];
		}

		unset($data['_language']);

		$language_id = isset($this->languages[$language_code]) ? (int)$this->languages[$language_code]['language_id'] : (int)$this->config->get('config_language_id');
		$language_prefix = '';

		if (count($this->languages) > 1 && $language_code != $this->config->get('config_language') && isset($this->language_url_prefixes[$language_code])) {
			$language_prefix = '/' . $this->language_url_prefixes[$language_code];
		}

		$home = isset($data['route']) && $data['route'] == 'common/home';

		if ($home) {
			unset($data['route']);
		}

		foreach ($data as $key => $value) {
			if (isset($data['route'])) {
				if (($data['route'] == 'product/product' && $key == 'product_id') || (($data['route'] == 'product/manufacturer/info' || $data['route'] == 'product/product') && $key == 'manufacturer_id') || ($data['route'] == 'information/information' && $key == 'information_id')) {
					$keyword = $this->getSeoKeyword($key . '=' . (int)$value, $language_id);

					if ($keyword) {
						$url .= '/' . $keyword;

						unset($data[$key]);
					}
				} elseif ($key == 'path') {
					$categories = explode('_', $value);

					foreach ($categories as $category) {
						$keyword = $this->getSeoKeyword('category_id=' . (int)$category, $language_id);

						if ($keyword) {
							$url .= '/' . $keyword;
						} else {
							$url = '';

							break;
						}
					}

					unset($data[$key]);
				}
			}
		}

		if (!$url && isset($data['route']) && $data['route'] != 'common/home') {
			$keyword = $this->getSeoKeyword($data['route'], $language_id);

			if ($keyword) {
				$url = '/' . $keyword;

				unset($data['route']);
			}
		}

		if ($url) {
			unset($data['route']);

			$query = '';

			if ($data) {
				foreach ($data as $key => $value) {
					$query .= '&' . rawurlencode((string)$key) . '=' . rawurlencode((is_array($value) ? http_build_query($value) : (string)$value));
				}

				if ($query) {
					$query = '?' . str_replace('&', '&amp;', trim($query, '&'));
				}
			}

			return $url_info['scheme'] . '://' . $url_info['host'] . (isset($url_info['port']) ? ':' . $url_info['port'] : '') . str_replace('/index.php', '', $url_info['path']) . $language_prefix . $url . $query;
		} elseif ($language_prefix || $home) {
			$query = '';

			if ($data) {
				$query = '?' . str_replace('&', '&amp;', http_build_query($data));
			}

			return $url_info['scheme'] . '://' . $url_info['host'] . (isset($url_info['port']) ? ':' . $url_info['port'] : '') . str_replace('/index.php', '', $url_info['path']) . $language_prefix . '/' . $query;
		} else {
			$query = '';

			if ($data) {
				$query = '?' . str_replace('&', '&amp;', http_build_query($data));
			}

			return $url_info['scheme'] . '://' . $url_info['host'] . (isset($url_info['port']) ? ':' . $url_info['port'] : '') . $url_info['path'] . $query;
		}
	}

	private function getSeoKeyword($query, $language_id) {
		$result = $this->db->query("SELECT keyword FROM " . DB_PREFIX . "seo_url WHERE `query` = '" . $this->db->escape($query) . "' AND store_id = '" . (int)$this->config->get('config_store_id') . "' AND language_id = '" . (int)$language_id . "' AND keyword != '' ORDER BY seo_url_id ASC LIMIT 1");

		return $result->num_rows ? $result->row['keyword'] : '';
	}
}
