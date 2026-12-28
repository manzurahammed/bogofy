import React, { useRef, useState } from "react";
import PropTypes from "prop-types";
import { __, _n, sprintf } from "@wordpress/i18n";
import { useQueryClient } from "@tanstack/react-query";
import { Modal } from "../../Shared/Modal";
import { DownloadIcon, UploadIcon } from "../../Icons";
import { exportRules, importRules } from "../../../services/rulesApi";
import { useNotification } from "../../../hooks/useNotification";

function downloadJson(data, filename) {
  const blob = new Blob([JSON.stringify(data, null, 2)], {
    type: "application/json",
  });
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");

  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}

function idList(ids) {
  return ids.map((id) => `#${id}`).join(", ");
}

function ImportResult({ result }) {
  const flagged = result.imported.filter(
    (rule) => rule.missing_products.length || rule.missing_categories.length,
  );

  return (
    <div className="bogo-transfer">
      <p className="bogo-transfer__summary">
        {sprintf(
          /* translators: %d: number of rules imported */
          _n(
            "%d rule imported. It's inactive until you turn it on.",
            "%d rules imported. They're inactive until you turn them on.",
            result.imported.length,
            "bogofy",
          ),
          result.imported.length,
        )}
      </p>

      {flagged.length > 0 && (
        <>
          <h3 className="bogo-transfer__heading">
            {__("Check these rules: some IDs aren't on this store", "bogofy")}
          </h3>
          <ul className="bogo-transfer__list">
            {flagged.map((rule) => (
              <li
                key={rule.index}
                className="bogo-transfer__item bogo-transfer__item--warning"
              >
                <strong>{rule.title}</strong>
                {rule.missing_products.length > 0 && (
                  <span className="bogo-transfer__detail">
                    {sprintf(
                      /* translators: %s: list of product IDs */
                      __("Missing products: %s", "bogofy"),
                      idList(rule.missing_products),
                    )}
                  </span>
                )}
                {rule.missing_categories.length > 0 && (
                  <span className="bogo-transfer__detail">
                    {sprintf(
                      /* translators: %s: list of category IDs */
                      __("Missing categories: %s", "bogofy"),
                      idList(rule.missing_categories),
                    )}
                  </span>
                )}
              </li>
            ))}
          </ul>
        </>
      )}

      {result.failed.length > 0 && (
        <>
          <h3 className="bogo-transfer__heading">
            {sprintf(
              /* translators: %d: number of rules not imported */
              _n(
                "%d rule wasn't imported",
                "%d rules weren't imported",
                result.failed.length,
                "bogofy",
              ),
              result.failed.length,
            )}
          </h3>
          <ul className="bogo-transfer__list">
            {result.failed.map((rule) => (
              <li
                key={rule.index}
                className="bogo-transfer__item bogo-transfer__item--error"
              >
                <strong>
                  {rule.title ||
                    sprintf(
                      /* translators: %d: position of the rule in the file */
                      __("Rule %d in the file", "bogofy"),
                      rule.index + 1,
                    )}
                </strong>
                <span className="bogo-transfer__detail">{rule.message}</span>
              </li>
            ))}
          </ul>
        </>
      )}
    </div>
  );
}

ImportResult.propTypes = {
  result: PropTypes.shape({
    imported: PropTypes.arrayOf(
      PropTypes.shape({
        index: PropTypes.number,
        title: PropTypes.string,
        missing_products: PropTypes.arrayOf(PropTypes.number),
        missing_categories: PropTypes.arrayOf(PropTypes.number),
      }),
    ).isRequired,
    failed: PropTypes.arrayOf(
      PropTypes.shape({
        index: PropTypes.number,
        title: PropTypes.string,
        message: PropTypes.string,
      }),
    ).isRequired,
  }).isRequired,
};

function RuleTransferActions({ selectedIds, onImported }) {
  const fileInput = useRef(null);
  const queryClient = useQueryClient();
  const { success, error } = useNotification();
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState(null);

  const handleExport = async () => {
    setBusy(true);

    try {
      const data = await exportRules(selectedIds);
      const date = new Date().toISOString().slice(0, 10);

      downloadJson(data, `bogofy-rules-${date}.json`);
      success(
        sprintf(
          /* translators: %d: number of rules exported */
          _n(
            "%d rule exported.",
            "%d rules exported.",
            data.rules.length,
            "bogofy",
          ),
          data.rules.length,
        ),
      );
    } catch (e) {
      error(e.message || __("The rules could not be exported.", "bogofy"));
    } finally {
      setBusy(false);
    }
  };

  const handleFile = async (event) => {
    const file = event.target.files?.[0];
    event.target.value = "";

    if (!file) {
      return;
    }

    let parsed;
    try {
      parsed = JSON.parse(await file.text());
    } catch {
      error(__("This file isn't valid JSON.", "bogofy"));
      return;
    }

    setBusy(true);

    try {
      const data = await importRules(parsed);
      setResult(data);
      onImported();
      queryClient.invalidateQueries({ queryKey: ["rules"] });
    } catch (e) {
      error(e.message || __("The rules could not be imported.", "bogofy"));
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <button
        type="button"
        className="bogo-button bogo-button--sm"
        onClick={handleExport}
        disabled={busy}
      >
        <DownloadIcon size={14} />{" "}
        {selectedIds.length
          ? sprintf(
              /* translators: %d: number of selected rules */
              __("Export selected (%d)", "bogofy"),
              selectedIds.length,
            )
          : __("Export all", "bogofy")}
      </button>
      <button
        type="button"
        className="bogo-button bogo-button--sm"
        onClick={() => fileInput.current?.click()}
        disabled={busy}
      >
        <UploadIcon size={14} /> {__("Import", "bogofy")}
      </button>
      <input
        ref={fileInput}
        type="file"
        accept="application/json,.json"
        className="bogo-transfer__file"
        onChange={handleFile}
        aria-label={__("Rules file to import", "bogofy")}
      />

      <Modal
        isOpen={result !== null}
        onClose={() => setResult(null)}
        title={__("Import finished", "bogofy")}
      >
        {result && <ImportResult result={result} />}
      </Modal>
    </>
  );
}

RuleTransferActions.propTypes = {
  selectedIds: PropTypes.arrayOf(PropTypes.number).isRequired,
  onImported: PropTypes.func.isRequired,
};

export default RuleTransferActions;
