<?php
class ModelLocalisationLanguage extends Model {
	public function getLanguage($language_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "language WHERE language_id = '" . (int)$language_id . "'");

		return $query->row;
	}

	public function getLanguages() {
		$language_data = $this->cache->get('catalog.language');

		if (!$language_data) {
			$language_data = array();

			$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "language WHERE status = '1' ORDER BY sort_order, name");

			foreach ($query->rows as $result) {
				$language_data[$result['code']] = array(
					'language_id' => $result['language_id'],
					'name'        => $result['name'],
					'code'        => $result['code'],
					'locale'      => $result['locale'],
					'image'       => $result['image'],
					'directory'   => $result['directory'],
					'sort_order'  => $result['sort_order'],
					'status'      => $result['status']
				);
			}

			$this->cache->set('catalog.language', $language_data);
		}

		return $language_data;
	}

	public function getUrlPrefixes($languages = array()) {
		if (!$languages) {
			$languages = $this->getLanguages();
		}

		$primary_codes = array();

		foreach ($languages as $code => $language) {
			$code_parts = explode('-', strtolower(str_replace('_', '-', $code)));
			$primary_code = (string)preg_replace('/[^a-z]/', '', $code_parts[0]);

			if ($primary_code) {
				$primary_codes[$primary_code] = isset($primary_codes[$primary_code]) ? $primary_codes[$primary_code] + 1 : 1;
			}
		}

		$prefixes = array();
		$used = array();

		foreach ($languages as $code => $language) {
			$normalized_code = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(str_replace('_', '-', $code))), '-');
			$code_parts = explode('-', strtolower(str_replace('_', '-', $code)));
			$primary_code = (string)preg_replace('/[^a-z]/', '', $code_parts[0]);
			$candidates = array();

			if ($primary_code && $primary_codes[$primary_code] == 1) {
				$candidates[] = $primary_code;
			}

			if ($normalized_code) {
				$candidates[] = $normalized_code;
			}

			$candidates[] = 'language-' . (int)$language['language_id'];
			$prefix = '';

			foreach (array_unique($candidates) as $candidate) {
				if (!isset($used[$candidate]) && !$this->hasSeoKeyword($candidate)) {
					$prefix = $candidate;
					break;
				}
			}

			if (!$prefix) {
				$suffix = 2;
				$prefix = 'language-' . (int)$language['language_id'] . '-' . $suffix;

				while (isset($used[$prefix]) || $this->hasSeoKeyword($prefix)) {
					$prefix = 'language-' . (int)$language['language_id'] . '-' . ++$suffix;
				}
			}

			$prefixes[$code] = $prefix;
			$used[$prefix] = true;
		}

		return $prefixes;
	}

	private function hasSeoKeyword($keyword) {
		$query = $this->db->query("SELECT seo_url_id FROM " . DB_PREFIX . "seo_url WHERE keyword = '" . $this->db->escape($keyword) . "' AND store_id = '" . (int)$this->config->get('config_store_id') . "' LIMIT 1");

		return (bool)$query->num_rows;
	}
}
