import { useThemedStyles } from '../theme/ThemeProvider';
import { Text } from './Typography';
import React, { useEffect, useRef, useState } from 'react';
import { View, Pressable, StyleSheet, Animated, LayoutChangeEvent, useWindowDimensions } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Ionicons } from '@expo/vector-icons';
import { colors, radius } from '../theme/index';
import type { AppTab } from '../screens/app/DashboardScreens';

interface TabBarProps {
  tabs: AppTab[];
  activeTab: AppTab;
  onSelect: (tab: AppTab) => void;
}

type IoniconsName = React.ComponentProps<typeof Ionicons>['name'];

const TAB_CONFIG: Record<AppTab, { label: string; activeIcon: IoniconsName; inactiveIcon: IoniconsName }> = {
  settings: { label: 'Settings', activeIcon: 'settings', inactiveIcon: 'settings-outline' },
  messages: { label: 'Messages', activeIcon: 'chatbubbles', inactiveIcon: 'chatbubbles-outline' },
  teacher_communications: { label: 'Communications', activeIcon: 'chatbubbles', inactiveIcon: 'chatbubbles-outline' },
  daily_attendance: { label: 'Daily register', activeIcon: 'checkbox', inactiveIcon: 'checkbox-outline' },
  subject_attendance: { label: 'Subject register', activeIcon: 'book', inactiveIcon: 'book-outline' },
  attendance_reports: { label: 'Attendance reports', activeIcon: 'bar-chart', inactiveIcon: 'bar-chart-outline' },
  student_schedule: { label: 'Timetable', activeIcon: 'calendar', inactiveIcon: 'calendar-outline' },
  student_calendar: { label: 'Calendar', activeIcon: 'today', inactiveIcon: 'today-outline' },
  class_access: { label: 'My Classes', activeIcon: 'people', inactiveIcon: 'people-outline' },
  teaching_access: { label: 'Teaching', activeIcon: 'book', inactiveIcon: 'book-outline' },
  reports_access: { label: 'Reports', activeIcon: 'bar-chart', inactiveIcon: 'bar-chart-outline' },
  school_access: { label: 'My School', activeIcon: 'school', inactiveIcon: 'school-outline' },
  class_students: { label: 'Students', activeIcon: 'people', inactiveIcon: 'people-outline' },
  teacher_schedule: { label: 'Timetable', activeIcon: 'calendar', inactiveIcon: 'calendar-outline' },
  home: { label: 'Home', activeIcon: 'home', inactiveIcon: 'home-outline' },
  attendance: { label: 'Attendance', activeIcon: 'calendar', inactiveIcon: 'calendar-outline' },
  homework: { label: 'Homework', activeIcon: 'book', inactiveIcon: 'book-outline' },
  results: { label: 'Results', activeIcon: 'trophy', inactiveIcon: 'trophy-outline' },
  payments: { label: 'Payments', activeIcon: 'wallet', inactiveIcon: 'wallet-outline' },
  more: { label: 'Profile', activeIcon: 'person', inactiveIcon: 'person-outline' },
  notifications: { label: 'Notices', activeIcon: 'notifications', inactiveIcon: 'notifications-outline' },
  leave: { label: 'Leave', activeIcon: 'calendar-number', inactiveIcon: 'calendar-number-outline' },
  add_marks: { label: 'Add marks', activeIcon: 'create', inactiveIcon: 'create-outline' },
  view_marks: { label: 'Marks', activeIcon: 'reader', inactiveIcon: 'reader-outline' },
  teacher_results: { label: 'Results', activeIcon: 'trophy', inactiveIcon: 'trophy-outline' },
  add_homework: { label: 'Add work', activeIcon: 'add-circle', inactiveIcon: 'add-circle-outline' },
};

export function BottomTabBar({ tabs, activeTab, onSelect }: TabBarProps) {
  const styles = useThemedStyles(baseStyles);
  const insets = useSafeAreaInsets();
  const { width } = useWindowDimensions();
  const compact = width < 380;
  const [containerWidth, setContainerWidth] = useState(0);

  const activeIndex = tabs.indexOf(activeTab);
  const slideAnim = useRef(new Animated.Value(activeIndex < 0 ? 0 : activeIndex)).current;

  // Calculate dynamic tab width based on actual container layout
  const horizontalPadding = 8;
  const availableWidth = containerWidth - horizontalPadding * 2;
  const tabWidth = tabs.length > 0 ? availableWidth / tabs.length : 0;

  useEffect(() => {
    if (activeIndex >= 0) {
      Animated.spring(slideAnim, {
        toValue: activeIndex,
        useNativeDriver: true,
        tension: 70,
        friction: 12,
      }).start();
    }
  }, [activeIndex, slideAnim]);

  const handleLayout = (e: LayoutChangeEvent) => {
    setContainerWidth(e.nativeEvent.layout.width);
  };

  const indicatorTranslateX = slideAnim.interpolate({
    inputRange: tabs.map((_, i) => i),
    outputRange: tabs.map((_, i) => i * tabWidth),
    extrapolate: 'clamp',
  });

  return (
    <View style={[styles.outerContainer, { paddingBottom: Math.max(insets.bottom, 12) }]}>
      <View style={styles.floatingBar} onLayout={handleLayout}>
        {/* Sliding Pill Background Indicator */}
        {tabWidth > 0 && (
          <Animated.View
            style={[
              styles.activeIndicator,
              {
                width: tabWidth - 6,
                transform: [{ translateX: indicatorTranslateX }],
              },
            ]}
          />
        )}

        {/* Tab Items */}
        {tabs.map((tab) => {
          const isActive = activeTab === tab;
          const config = TAB_CONFIG[tab];
          const iconName = isActive ? config.activeIcon : config.inactiveIcon;

          return (
            <TabButton
              key={tab}
              label={config.label}
              iconName={iconName}
              isActive={isActive}
              compact={compact}
              onPress={() => onSelect(tab)}
            />
          );
        })}
      </View>
    </View>
  );
}

// Sub-component for smooth press scale animations
function TabButton({
  label,
  iconName,
  isActive,
  compact,
  onPress,
}: {
  label: string;
  iconName: IoniconsName;
  isActive: boolean;
  compact: boolean;
  onPress: () => void;
}) {
  const styles = useThemedStyles(baseStyles);
  const scaleAnim = useRef(new Animated.Value(1)).current;

  const handlePressIn = () => {
    Animated.spring(scaleAnim, {
      toValue: 0.92,
      useNativeDriver: true,
      speed: 20,
    }).start();
  };

  const handlePressOut = () => {
    Animated.spring(scaleAnim, {
      toValue: 1,
      useNativeDriver: true,
      speed: 20,
    }).start();
  };

  return (
    <Pressable
      onPress={onPress}
      onPressIn={handlePressIn}
      onPressOut={handlePressOut}
      accessibilityRole="tab"
      accessibilityState={{ selected: isActive }}
      style={styles.tabItem}
      hitSlop={6}
    >
      <Animated.View style={[styles.tabContent, { transform: [{ scale: scaleAnim }] }]}>
        <Ionicons
          name={iconName}
          size={compact ? 19 : 21}
          color={isActive ? colors.secondary : colors.textMuted}
        />
        <Text numberOfLines={1} style={[styles.labelText, compact && styles.labelCompact, isActive ? styles.labelActive : styles.labelInactive]}>
          {label}
        </Text>
      </Animated.View>
    </Pressable>
  );
}

const baseStyles = StyleSheet.create({
  outerContainer: {
    backgroundColor: colors.surface,
    borderTopWidth: StyleSheet.hairlineWidth,
    borderTopColor: colors.border,
    paddingHorizontal: 10,
    paddingTop: 8,
  },
  floatingBar: {
    flexDirection: 'row',
    height: 66,
    backgroundColor: colors.surface,
    borderRadius: radius.lg ?? 24,
    paddingHorizontal: 8,
    alignItems: 'center',
    position: 'relative',

  },
  activeIndicator: {
    position: 'absolute',
    left: 11,
    height: 52,
    backgroundColor: colors.primary,
    borderRadius: radius.md ?? 16,
  },
  tabItem: {
    flex: 1,
    height: '100%',
    alignItems: 'center',
    justifyContent: 'center',
    zIndex: 1,
  },
  tabContent: {
    alignItems: 'center',
    justifyContent: 'center',
  },
  labelText: {
    fontSize: 10,
    marginTop: 3,
    letterSpacing: 0.2,
  },
  labelCompact: {
    fontSize: 9,
    letterSpacing: 0,
  },
  labelActive: {
    color: colors.secondary,
    fontWeight: '800',
  },
  labelInactive: {
    color: colors.textMuted,
    fontWeight: '600',
  },
});

const styles = baseStyles;
