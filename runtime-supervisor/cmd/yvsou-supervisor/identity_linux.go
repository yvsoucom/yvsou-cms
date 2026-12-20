// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"errors"
	"fmt"
)

type pluginIdentity struct {
	UID uint32 `json:"uid"`
	GID uint32 `json:"gid"`
}

type identityRange struct {
	First uint32
	Last  uint32
}

// planPluginIdentity is deliberately a pure planner. It does not create users,
// groups, passwd entries, home directories, or modify host account databases.
// A future privileged provisioner must re-check host account databases and
// persist this assignment transactionally before any unit can be launched.
func planPluginIdentity(id string, uidRange, gidRange identityRange, assignments map[string]pluginIdentity, occupiedUIDs, occupiedGIDs map[uint32]bool) (pluginIdentity, error) {
	if !pluginID.MatchString(id) {
		return pluginIdentity{}, errors.New("invalid plugin identifier")
	}
	if !validIdentityRange(uidRange) || !validIdentityRange(gidRange) {
		return pluginIdentity{}, errors.New("invalid reserved identity range")
	}
	usedUIDs := make(map[uint32]string, len(assignments))
	usedGIDs := make(map[uint32]string, len(assignments))
	for plugin, identity := range assignments {
		if !pluginID.MatchString(plugin) || identity.UID < uidRange.First || identity.UID > uidRange.Last || identity.GID < gidRange.First || identity.GID > gidRange.Last {
			return pluginIdentity{}, fmt.Errorf("invalid persisted identity assignment for %q", plugin)
		}
		if previous, exists := usedUIDs[identity.UID]; exists {
			return pluginIdentity{}, fmt.Errorf("UID collision between %q and %q", previous, plugin)
		}
		if previous, exists := usedGIDs[identity.GID]; exists {
			return pluginIdentity{}, fmt.Errorf("GID collision between %q and %q", previous, plugin)
		}
		usedUIDs[identity.UID] = plugin
		usedGIDs[identity.GID] = plugin
	}
	if existing, ok := assignments[id]; ok {
		if occupiedUIDs[existing.UID] || occupiedGIDs[existing.GID] {
			return pluginIdentity{}, errors.New("persisted plugin identity conflicts with a host account")
		}
		return existing, nil
	}
	uid, ok := firstFreeIdentity(uidRange, usedUIDs, occupiedUIDs)
	if !ok {
		return pluginIdentity{}, errors.New("reserved plugin UID range exhausted")
	}
	gid, ok := firstFreeIdentity(gidRange, usedGIDs, occupiedGIDs)
	if !ok {
		return pluginIdentity{}, errors.New("reserved plugin GID range exhausted")
	}
	return pluginIdentity{UID: uid, GID: gid}, nil
}

func validIdentityRange(r identityRange) bool {
	return r.First >= 10000 && r.Last >= r.First && r.Last <= 60000
}

func firstFreeIdentity(r identityRange, assigned map[uint32]string, occupied map[uint32]bool) (uint32, bool) {
	for candidate := r.First; ; candidate++ {
		if _, exists := assigned[candidate]; !exists && !occupied[candidate] {
			return candidate, true
		}
		if candidate == r.Last {
			break
		}
	}
	return 0, false
}
