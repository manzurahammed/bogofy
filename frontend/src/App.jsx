import React from "react";
import Dashboard from "./pages/Dashboard";
import RulesPage from "./pages/RulesPage";
import CreateRulePage from "./pages/CreateRulePage";
import EditRulePage from "./pages/EditRulePage";
import SettingsPage from "./pages/SettingsPage";
import HelpPage from "./pages/HelpPage";
import CartTestPage from "./pages/CartTestPage";
import CalendarPage from "./pages/CalendarPage";
import { NotificationProvider } from "./hooks/useNotification";

function App() {
  const params = new URLSearchParams(window.location.search);
  const tab = params.get("tab") || "dashboard";
  const action = params.get("action");
  const ruleId = params.get("rule_id");

  const renderContent = () => {
    if (action === "create") {
      return <CreateRulePage />;
    }

    if (action === "edit" && ruleId) {
      return <EditRulePage ruleId={Number.parseInt(ruleId, 10)} />;
    }

    switch (tab) {
      case "rules":
        return <RulesPage />;
      case "settings":
        return <SettingsPage />;
      case "cart-test":
        return <CartTestPage />;
      case "calendar":
        return <CalendarPage />;
      case "help":
        return <HelpPage />;
      case "dashboard":
      default:
        return <Dashboard />;
    }
  };

  return <NotificationProvider>{renderContent()}</NotificationProvider>;
}

export default App;
