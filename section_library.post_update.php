<?php

/**
 * @file
 * Post update functions for Section Library.
 */

use Drupal\Core\Entity\Sql\SqlContentEntityStorage;
use Symfony\Component\Yaml\Yaml;

/**
 * Update section_library_template entity to be fieldable.
 */
function section_library_post_update_make_templates_fieldable(&$sandbox) {
  $entityUpdateManager = \Drupal::entityDefinitionUpdateManager();
  $entity_type = $entityUpdateManager->getEntityType('section_library_template');
  if (!$entity_type) {
    return;
  }
  // Make sure we need to update the entity type.
  if ($entity_type->getStorageClass() instanceof SqlContentEntityStorage) {
    return;
  }
  // Update the template entity settings.
  $entity_type->setStorageClass(SqlContentEntityStorage::class);
  $entity_type->set('field_ui_base_route', 'entity.section_library_template.collection');
  $entity_type->set('data_table', 'section_library_template_field_data');
  $last_installed_schema_repository = \Drupal::service('entity.last_installed_schema.repository');
  $field_storage_definitions = $last_installed_schema_repository->getLastInstalledFieldStorageDefinitions('section_library_template');
  $entityUpdateManager->updateFieldableEntityType($entity_type, $field_storage_definitions, $sandbox);
  return t('Section library templates have been converted to be fieldable.');
}

/**
 * Update section library views to use image field instead of file.
 */
function section_library_post_update_image_fields_in_views(&$sandbox) {
  $config_factory = \Drupal::configFactory();

  // Make sure the section library collection view exists.
  $view = $config_factory->getEditable('views.view.section_library');

  // Create the view if it doesn't exist.
  if (!$view->isNew()) {
    $config_path = \Drupal::service('extension.list.module')->getPath('section_library') . '/config/install/';
    $data = Yaml::parseFile($config_path . 'views.view.section_library.yml');
    $view->setData($data)->save(TRUE);
    return t('Imported default section library collection view.');
  }

  // Otherwise, update the existing views.
  foreach ($config_factory->listAll('views.view.') as $view_config_name) {
    $view = $config_factory->getEditable($view_config_name);
    $base_table = $view->get('base_table');

    // Find section library template views.
    if ($base_table === 'section_library_template') {
      // Go through each display on the section library template view.
      $displays = $view->get('display');
      foreach ($displays as $display_name => $display) {
        // Look for instances of the image field.
        if (!empty($display['display_options']['fields'])) {
          $base = '';
          foreach ($display['display_options']['fields'] as $field_name => $field) {
            if ($field_name === 'image__target_id' && isset($field['entity_type']) &&
              $field['entity_type'] === 'section_library_template') {
              // Update the field type to image.
              $base = "display.$display_name.display_options.fields.$field_name";
              $view->set($base . '.alter.alter_text', FALSE);
              $view->set($base . '.alter.text', '');
              $view->set($base . '.type', 'image');
              $view->set($base . '.settings.image_link', '');
              $view->set($base . '.settings.image_style', '');
              $view->set($base . '.settings.image_loading.attribute', 'lazy');
            }
          }
          if (!empty($base)) {
            $view->set('dependencies.module', ['image', 'options', 'section_library', 'user']);
          }
        }
      }
    }

    $view->save(TRUE);
  }

  return t('Updated section library template views to use image instead of file field.');
}
