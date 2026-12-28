import { useQuery, useMutation, useQueryClient } from "@tanstack/react-query";
import * as settingsApi from "../services/settingsApi";

/**
 * Hook for fetching settings.
 *
 * @returns {Object}
 */
export function useSettings() {
  return useQuery({
    queryKey: ["settings"],
    queryFn: settingsApi.getSettings,
  });
}

/**
 * Hook for updating settings.
 *
 * @returns {Object}
 */
export function useUpdateSettings() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (data) => settingsApi.updateSettings(data),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["settings"] });
    },
  });
}

/**
 * Hook for fetching dashboard stats.
 *
 * @returns {Object}
 */
export function useStats() {
  return useQuery({
    queryKey: ["stats"],
    queryFn: settingsApi.getStats,
  });
}

/**
 * Hook for the dashboard trend chart.
 *
 * @param {number} days - 7, 30 or 90.
 * @returns {Object}
 */
export function useStatsTrends(days) {
  return useQuery({
    queryKey: ["stats", "trends", days],
    queryFn: () => settingsApi.getStatsTrends(days),
    placeholderData: (previous) => previous,
  });
}

export default {
  useSettings,
  useUpdateSettings,
  useStats,
  useStatsTrends,
};
