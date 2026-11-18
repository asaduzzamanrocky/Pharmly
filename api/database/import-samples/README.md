# Medicine import samples

    php artisan medicine:import database/import-samples/medicines-sample.csv --dry-run
    php artisan medicine:import database/import-samples/medicines-sample.csv

Columns (header row required; only `name`, `strength` and `dosage_form` are required):
name, generic, drug_class, strength, dosage_form, manufacturer, category, unit, mrp, selling_price, tax_rate,
units_per_strip, strips_per_box, requires_prescription (yes/no), is_controlled (yes/no), barcode, dgda_reg_no, reorder_level.

* Prices are per **smallest unit** (one tablet / capsule / bottle). `selling_price` defaults to `mrp`.
* A medicine is matched on name + strength + dosage form + manufacturer (case and spacing ignored), so running the
  file again updates the rows instead of duplicating them. Hand-made medicines (not from an import) are not matched.
* If your file uses other column names, write a mapping file like `medicines-sample-mapping.json`
  (our field -> your column header) and pass it with `--map=`.
* Imported medicines are not sold online (`is_online` off); a controlled medicine always requires a prescription.
* Only import data you have the right to use. Never scrape a website without permission.
